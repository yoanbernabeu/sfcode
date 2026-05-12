<?php

declare(strict_types=1);

namespace Sfcode\Tool;

use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool('read', 'Reads a text file. Returns the content with line numbers. Supports offset/limit for large files.')]
final class ReadTool
{
    public function __invoke(
        string $path,
        int $offset = 0,
        int $limit = 2000,
    ): string {
        $real = realpath($path) ?: $path;
        if (!is_file($real)) {
            return "ERROR: file not found: {$path}";
        }

        $lines = file($real, \FILE_IGNORE_NEW_LINES);
        if (false === $lines) {
            return "ERROR: unable to read {$path}";
        }

        $slice = \array_slice($lines, $offset, $limit);

        $out = '';
        foreach ($slice as $i => $line) {
            $n = $offset + $i + 1;
            $out .= \sprintf("%5d\t%s\n", $n, $line);
        }

        return '' !== $out ? $out : '(empty file or out of range)';
    }
}
