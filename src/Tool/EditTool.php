<?php

declare(strict_types=1);

namespace Sfcode\Tool;

use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool(
    'edit',
    'Replaces an EXACT string with another in a file. The old_string must be unique within the file — if not, add surrounding context to make it unique. Prefer this tool over `write` to modify an existing file.'
)]
final class EditTool
{
    public function __invoke(string $path, string $old_string, string $new_string): string
    {
        if (!is_file($path)) {
            return "ERROR: {$path} not found";
        }

        $content = file_get_contents($path);
        if (false === $content) {
            return "ERROR: unable to read {$path}";
        }

        $count = substr_count($content, $old_string);
        if (0 === $count) {
            return "ERROR: old_string not found in {$path}";
        }
        if ($count > 1) {
            return "ERROR: old_string appears {$count} times — widen the context to make it unique";
        }

        $new = str_replace($old_string, $new_string, $content);
        file_put_contents($path, $new);

        return "OK: 1 replacement in {$path}";
    }
}
