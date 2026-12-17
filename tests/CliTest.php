<?php

declare(strict_types=1);

namespace LockWire\Tests;

final class CliTest extends TestCase
{
    /**
     * @return array{code: int, stdout: string, stderr: string}
     */
    private function runCli(string $args): array
    {
        $bin = escapeshellarg(realpath(__DIR__ . '/../bin/lockwire') ?: '');
        $php = escapeshellarg(PHP_BINARY);
        $cmd = "{$php} {$bin} {$args}";

        $descriptors = [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $proc = proc_open($cmd, $descriptors, $pipes);
        $this->assertTrue(is_resource($proc), 'Failed to spawn CLI process');

        $stdout = stream_get_contents($pipes[1]) ?: '';
        $stderr = stream_get_contents($pipes[2]) ?: '';
        fclose($pipes[1]);
        fclose($pipes[2]);

        $code = proc_close($proc);
        return ['code' => $code, 'stdout' => $stdout, 'stderr' => $stderr];
    }

    public function testVersionAndParseCommands(): void
    {
        $ver = $this->runCli('--version');
        $this->assertSame(0, $ver['code']);
        $this->assertStringContains('lockwire 0.1.0', $ver['stdout']);

        $parsed = $this->runCli('parse 2.4.0-rc.1+build.42 --json');
        $this->assertSame(0, $parsed['code']);
        $json = json_decode($parsed['stdout'], true);
        $this->assertSame('2.4.0-rc.1+build.42', $json['normalized']);
        $this->assertSame('rc', $json['stability']);
    }

    public function testCheckAndAlgebraCommands(): void
    {
        $ok = $this->runCli('check 1.8.2 "^1.2" --json');
        $this->assertSame(0, $ok['code']);
        $data = json_decode($ok['stdout'], true);
        $this->assertTrue($data['satisfied']);

        $miss = $this->runCli('check 2.0.0 "^1.2"');
        $this->assertSame(2, $miss['code']);
        $this->assertStringContains('NO MATCH', $miss['stdout']);

        $inter = $this->runCli('algebra intersect "^1.2" ">=1.5.0 <3.0.0" --json');
        $this->assertSame(0, $inter['code']);
        $interData = json_decode($inter['stdout'], true);
        $this->assertSame('>=1.5.0 <2.0.0', $interData['canonical']);

        $sub = $this->runCli('algebra subset "^1.4" ">=1.0 <2.0"');
        $this->assertSame(0, $sub['code']);
        $this->assertStringContains('SUBSET: TRUE', $sub['stdout']);
    }

    public function testSolveDiffAndMermaidCommands(): void
    {
        $manifest = escapeshellarg(realpath(__DIR__ . '/../examples/manifest.json') ?: '');
        $conflict = escapeshellarg(realpath(__DIR__ . '/../examples/conflict_manifest.json') ?: '');
        $before = escapeshellarg(realpath(__DIR__ . '/../examples/lock_before.json') ?: '');
        $after = escapeshellarg(realpath(__DIR__ . '/../examples/lock_after.json') ?: '');

        $solved = $this->runCli("solve {$manifest} --json");
        $this->assertSame(0, $solved['code']);
        $solvedJson = json_decode($solved['stdout'], true);
        $this->assertTrue($solvedJson['solved']);
        $this->assertSame('2.3.1', $solvedJson['packages']['acme/http-client']);
        $this->assertSame('1.9.4', $solvedJson['packages']['acme/logger']);

        $failed = $this->runCli("solve {$conflict}");
        $this->assertSame(2, $failed['code']);
        $this->assertStringContains('acme/psr-http', $failed['stdout']);

        $diff = $this->runCli("diff {$before} {$after} --json");
        $this->assertSame(0, $diff['code']);
        $diffJson = json_decode($diff['stdout'], true);
        $this->assertTrue($diffJson['hasBreakingChanges']);

        $mmd = $this->runCli("mermaid {$manifest}");
        $this->assertSame(0, $mmd['code']);
        $this->assertStringContains('flowchart TD', $mmd['stdout']);
    }
}
