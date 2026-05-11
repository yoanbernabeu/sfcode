<?php

declare(strict_types=1);

namespace Sfcode\Tool;

use Symfony\AI\Agent\Toolbox\Attribute\AsTool;
use Symfony\Component\Filesystem\Filesystem;

#[AsTool('write', 'Crée ou écrase un fichier avec le contenu fourni. Crée les dossiers parents si nécessaire.')]
final class WriteTool
{
    public function __invoke(string $path, string $content): string
    {
        (new Filesystem())->dumpFile($path, $content);
        return sprintf('OK : %d octets écrits dans %s', strlen($content), $path);
    }
}
