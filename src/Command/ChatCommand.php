<?php

declare(strict_types=1);

namespace Sfcode\Command;

use Sfcode\Agent\AgentLoop;
use Sfcode\Agent\MessageHistory;
use Sfcode\Console\Renderer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Chapitre 3 : on passe par AgentLoop, qui peut maintenant boucler sur des tools.
 * Toujours en mode one-shot (un seul tour utilisateur). Le REPL arrive au chapitre 5.
 */
#[AsCommand(name: 'chat', description: 'Démarre une session sfcode')]
final class ChatCommand extends Command
{
    public function __construct(
        private readonly AgentLoop $agent,
        private readonly Renderer $renderer,
        private readonly string $projectDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('prompt', InputArgument::OPTIONAL, 'Prompt one-shot');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $this->renderer->attach($io);
        $this->renderer->banner();

        $systemPrompt = file_get_contents($this->projectDir . '/prompts/system.txt');
        $history = new MessageHistory($systemPrompt);

        $userPrompt = $input->getArgument('prompt') ?? $io->ask('❯');
        if ($userPrompt === null || $userPrompt === '') {
            return Command::SUCCESS;
        }

        try {
            $reply = $this->agent->turn($history, $userPrompt);
            $this->renderer->assistant($reply);
        } catch (\Throwable $e) {
            $this->renderer->error($e->getMessage());
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
