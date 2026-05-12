<?php

declare(strict_types=1);

namespace Sfcode\Tool;

use Symfony\AI\Agent\Toolbox\Attribute\AsTool;
use Symfony\Component\Finder\Finder;

#[AsTool(
    'glob',
    'Trouve des fichiers par motif, récursivement depuis la racine du projet. UN SEUL appel couvre toute l\'arborescence — n\'appelle pas par sous-dossier. Exemples : "*.php" (tous les .php du repo), "**/*.twig", "src/Controller/*.php". Max 200 résultats.'
)]
final class GlobTool
{
    public function __invoke(string $pattern, string $path = '.'): string
    {
        $base = rtrim($path, '/') ?: '.';

        $finder = (new Finder())
            ->in($base)
            ->files()
            ->name(basename($pattern))
            ->sortByName()
            ->ignoreDotFiles(true)
            ->ignoreVCS(true);

        $dir = trim(dirname($pattern), '.');
        if ($dir !== '' && $dir !== '/' && $dir !== '\\') {
            $finder->path($dir);
        }

        $out = [];
        $i = 0;
        foreach ($finder as $file) {
            $out[] = $file->getRelativePathname();
            if (++$i >= 200) {
                $out[] = '… (tronqué à 200)';
                break;
            }
        }

        return $out === [] ? '(aucun match)' : implode("\n", $out);
    }
}
