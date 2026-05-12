<?php

declare(strict_types=1);

namespace Sfcode\Tool;

use Symfony\AI\Agent\Toolbox\Attribute\AsTool;
use Symfony\Component\Process\Process;
use Throwable;

#[AsTool('bash', 'Runs a shell command in the current working directory. 60 seconds timeout by default.')]
final class BashTool
{
    public function __invoke(string $command, int $timeout = 60): string
    {
        $process = Process::fromShellCommandline(
            command: $command,
            cwd: getcwd() ?: null,
            timeout: $timeout,
        );

        try {
            $process->run();
        } catch (Throwable $e) {
            return 'ERROR: '.$e->getMessage();
        }

        $stdout = trim($process->getOutput());
        $stderr = trim($process->getErrorOutput());
        $code = $process->getExitCode();

        $parts = ["exit_code: {$code}"];
        if ('' !== $stdout) {
            $parts[] = "stdout:\n{$stdout}";
        }
        if ('' !== $stderr) {
            $parts[] = "stderr:\n{$stderr}";
        }

        return implode("\n", $parts);
    }
}
