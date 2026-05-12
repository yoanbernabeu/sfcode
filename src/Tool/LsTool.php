<?php

declare(strict_types=1);

namespace Sfcode\Tool;

use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool('ls', 'Lists files and directories in a path. Visually distinguishes directories from files.')]
final class LsTool
{
    public function __invoke(string $path = '.'): string
    {
        if (!is_dir($path)) {
            return "ERROR: {$path} is not a directory";
        }

        $items = scandir($path) ?: [];
        $items = array_values(array_diff($items, ['.', '..']));
        sort($items);

        if ([] === $items) {
            return '(empty directory)';
        }

        $out = '';
        foreach ($items as $item) {
            $full = rtrim($path, '/').'/'.$item;
            $out .= (is_dir($full) ? '📁 ' : '📄 ').$item."\n";
        }

        return $out;
    }
}
