<?php

declare(strict_types=1);

namespace Sfcode\Console;

use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Sortie utilisateur de sfcode.
 *
 * Au chapitre 5 on a ajouté :
 * - `streamChunk()` pour afficher tokens au fil de l'eau ;
 * - `renderMarkdown()` pour colorer les blocs de code ` ``` ` ;
 * - `toolCall()` pour la ligne grise « collapsed » des appels d'outil.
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
        $this->io?->writeln("<fg=cyan>●</> " . $this->renderMarkdown($text));
    }

    public function toolCall(string $name, string $summary): void
    {
        $line = "  <fg=gray>⏵ {$name}";
        if ($summary !== '') {
            $line .= "({$summary})";
        }
        $line .= '</>';
        $this->io?->writeln($line);
    }

    public function info(string $text): void
    {
        $this->io?->writeln("<fg=gray>{$text}</>");
    }

    public function warn(string $text): void
    {
        $this->io?->writeln("<fg=yellow>⚠ {$text}</>");
    }

    public function error(string $text): void
    {
        $this->io?->writeln("<fg=red>✗ {$text}</>");
    }

    /**
     * Affichage incrémental d'un fragment de tokens reçu en streaming.
     * On contourne SymfonyStyle pour éviter ses auto-newlines.
     */
    public function streamChunk(string $delta): void
    {
        echo $delta;
        flush();
    }

    public function streamEnd(): void
    {
        echo "\n";
        flush();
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

    /**
     * Markdown ultra-léger pour terminal :
     * - blocs ```lang ... ``` colorés
     * - inline `code` souligné en cyan
     */
    public function renderMarkdown(string $text): string
    {
        $text = preg_replace_callback(
            '/```(\w+)?\n(.*?)```/s',
            static fn ($m) => "\n<fg=gray>```{$m[1]}</>\n<fg=cyan>" . rtrim($m[2]) . "</>\n<fg=gray>```</>",
            $text,
        );

        return preg_replace_callback(
            '/`([^`\n]+)`/',
            static fn ($m) => "<fg=cyan>{$m[1]}</>",
            (string) $text,
        );
    }
}
