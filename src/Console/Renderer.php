<?php

declare(strict_types=1);

namespace Sfcode\Console;

use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Sortie utilisateur de sfcode (banner, lignes user/assistant, helpers).
 *
 * Cette version est minimale : on l'enrichira au chapitre 5 avec le
 * streaming et un rendu markdown léger.
 */
final class Renderer
{
    private ?SymfonyStyle $io = null;

    public function attach(SymfonyStyle $io): void
    {
        $this->io = $io;
    }

    public function user(string $text): void
    {
        $this->io?->writeln("<fg=green>❯</> {$text}");
    }

    public function assistant(string $text): void
    {
        $this->io?->writeln("<fg=cyan>●</> {$text}");
    }

    public function info(string $text): void
    {
        $this->io?->writeln("<fg=gray>{$text}</>");
    }

    public function error(string $text): void
    {
        $this->io?->writeln("<fg=red>✗ {$text}</>");
    }

    public function banner(): void
    {
        $this->io?->writeln(<<<TXT
<fg=green>
            __                _
  ___ / _| ___ ___   __| | ___
 / __| |_ / __/ _ \ / _` |/ _ \
 \__ \  _| (_| (_) | (_| |  __/
 |___/_|  \___\___/ \__,_|\___|
</>
<fg=gray>SymfonyCode — un agent de code en PHP. Tape /help pour la liste des commandes.</>

TXT);
    }
}
