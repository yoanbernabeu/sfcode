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
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Chapitre 5 : on bascule en REPL.
 *
 * Comportement :
 * - `sfcode "prompt"` → mode one-shot (un seul tour, on rend la main).
 * - `sfcode`          → mode interactif (boucle Q/R, /exit pour sortir).
 */
#[AsCommand(name: 'chat', description: 'Démarre une session sfcode (REPL ou one-shot)')]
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
        $this->addArgument('prompt', InputArgument::OPTIONAL, 'Prompt one-shot (sinon mode REPL)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $this->renderer->attach($io);
        $this->renderer->banner();

        $systemPrompt = file_get_contents($this->projectDir . '/prompts/system.txt');
        $history = new MessageHistory($systemPrompt);

        // Mode one-shot.
        if (($prompt = $input->getArgument('prompt')) !== null) {
            $this->runTurn($history, $prompt);
            return Command::SUCCESS;
        }

        // Mode REPL.
        $helper = $this->getHelper('question');
        while (true) {
            $line = $helper->ask($input, $output, new Question("<fg=green>❯</> "));
            if ($line === null) {
                break; // Ctrl+D
            }

            $line = trim($line);
            if ($line === '') {
                continue;
            }

            if ($line === '/exit' || $line === '/quit') {
                break;
            }

            $this->runTurn($history, $line);
        }

        $this->renderer->info('À bientôt.');
        return Command::SUCCESS;
    }

    private function runTurn(MessageHistory $history, string $userInput): void
    {
        try {
            $reply = $this->agent->turn($history, $userInput);
            $this->renderer->assistant($reply);
        } catch (\Throwable $e) {
            $this->renderer->error($e->getMessage());
        }
    }
}
