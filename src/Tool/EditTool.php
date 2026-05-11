<?php

declare(strict_types=1);

namespace Sfcode\Tool;

use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool(
    'edit',
    'Remplace EXACTEMENT une chaîne par une autre dans un fichier. La chaîne old_string doit être unique dans le fichier — sinon fournir plus de contexte autour pour la rendre unique. Préférer ce tool à `write` pour modifier un fichier existant.'
)]
final class EditTool
{
    public function __invoke(string $path, string $old_string, string $new_string): string
    {
        if (!is_file($path)) {
            return "ERREUR : {$path} introuvable";
        }

        $content = file_get_contents($path);
        if ($content === false) {
            return "ERREUR : impossible de lire {$path}";
        }

        $count = substr_count($content, $old_string);
        if ($count === 0) {
            return "ERREUR : old_string introuvable dans {$path}";
        }
        if ($count > 1) {
            return "ERREUR : old_string apparaît {$count} fois — élargir le contexte pour la rendre unique";
        }

        $new = str_replace($old_string, $new_string, $content);
        file_put_contents($path, $new);

        return "OK : 1 remplacement dans {$path}";
    }
}
