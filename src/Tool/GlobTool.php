<?php

declare(strict_types=1);

namespace Sfcode\Tool;

use Symfony\AI\Agent\Toolbox\Attribute\AsTool;
use Symfony\Component\Finder\Finder;

#[AsTool(
    'glob',
    'Finds files matching a pattern, recursively from the project root. A SINGLE call covers the whole tree — do not call once per sub-directory. Examples: "*.php" (every .php in the repo), "**/*.twig", "src/Controller/*.php". Max 200 results.'
)]
final class GlobTool
{
    public function __invoke(string $pattern, string $path = '.'): string
    {
        $base = rtrim($path, '/') ?: '.';

        $finder = new Finder()
            ->in($base)
            ->files()
            ->name(basename($pattern))
            ->sortByName()
            ->ignoreDotFiles(true)
            ->ignoreVCS(true);

        $dir = trim(\dirname($pattern), '.');
        if ('' !== $dir && '/' !== $dir && '\\' !== $dir) {
            $finder->path($dir);
        }

        $out = [];
        $i = 0;
        foreach ($finder as $file) {
            $out[] = $file->getRelativePathname();
            if (++$i >= 200) {
                $out[] = '… (truncated at 200)';
                break;
            }
        }

        return [] === $out ? '(no match)' : implode("\n", $out);
    }
}
