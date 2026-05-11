<?php

declare(strict_types=1);

namespace Sfcode\Command;

use Sfcode\Console\Renderer;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Squelette : pour l'instant la commande affiche juste le banner.
 * Au chapitre 2, on lui apprendra à parler à OpenAI.
 */
#[AsCommand(name: 'chat', description: 'Démarre une session sfcode')]
final class ChatCommand extends Command
{
    public function __construct(
        private readonly PlatformInterface $platform,
        private readonly Renderer $renderer,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $this->renderer->attach($io);
        $this->renderer->banner();
        $this->renderer->info('Squelette en place (chapitre 1). Le LLM arrive au chapitre 2.');

        return Command::SUCCESS;
    }
}
