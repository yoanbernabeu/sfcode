<?php

declare(strict_types=1);

namespace Sfcode\Tool;

use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool('ls', 'Liste les fichiers et dossiers d\'un répertoire. Sépare visuellement dossiers et fichiers.')]
final class LsTool
{
    public function __invoke(string $path = '.'): string
    {
        if (!is_dir($path)) {
            return "ERREUR : {$path} n'est pas un dossier";
        }

        $items = scandir($path) ?: [];
        $items = array_values(array_diff($items, ['.', '..']));
        sort($items);

        if ($items === []) {
            return '(répertoire vide)';
        }

        $out = '';
        foreach ($items as $item) {
            $full = rtrim($path, '/') . '/' . $item;
            $out .= (is_dir($full) ? '📁 ' : '📄 ') . $item . "\n";
        }
        return $out;
    }
}
