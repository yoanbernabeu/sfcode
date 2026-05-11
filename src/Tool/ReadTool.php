<?php

declare(strict_types=1);

namespace Sfcode\Tool;

use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool('read', 'Lit un fichier texte. Retourne le contenu avec numéros de ligne. Supporte offset/limit pour les gros fichiers.')]
final class ReadTool
{
    public function __invoke(
        string $path,
        int $offset = 0,
        int $limit = 2000,
    ): string {
        $real = realpath($path) ?: $path;
        if (!is_file($real)) {
            return "ERREUR : fichier introuvable : {$path}";
        }

        $lines = file($real, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            return "ERREUR : impossible de lire {$path}";
        }

        $slice = array_slice($lines, $offset, $limit);

        $out = '';
        foreach ($slice as $i => $line) {
            $n = $offset + $i + 1;
            $out .= sprintf("%5d\t%s\n", $n, $line);
        }

        return $out !== '' ? $out : '(fichier vide ou hors plage)';
    }
}
