<?php

declare(strict_types=1);

namespace Sfcode\Command;

use Sfcode\Agent\AgentLoop;
use Sfcode\Agent\MessageHistory;
use Sfcode\Console\Renderer;
use Sfcode\Session\SessionStore;
use Sfcode\Slash\SlashRegistry;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Commande Console principale.
 *
 * Comportement :
 * - `sfcode "prompt"` → mode one-shot (un seul tour, on rend la main).
 * - `sfcode`          → mode interactif (REPL, /exit pour sortir).
 *
 * Les slash commands `/xxx` sont traitées par SlashRegistry *avant* le LLM.
 * Chaque tour est persisté dans `.sfcode/sessions/`.
 */
#[AsCommand(name: 'chat', description: 'Démarre une session sfcode (REPL ou one-shot)')]
final class ChatCommand extends Command
{
    public function __construct(
        private readonly AgentLoop $agent,
        private readonly SlashRegistry $slash,
        private readonly SessionStore $sessions,
        private readonly Renderer $renderer,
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

        $sessionId = date('Ymd-His');
        $history = new MessageHistory($this->agent->systemPrompt());

        if (($prompt = $input->getArgument('prompt')) !== null) {
            $this->runTurn($history, $prompt);
            $this->sessions->save($history, $sessionId);
            return Command::SUCCESS;
        }

        $this->renderer->info("Session : {$sessionId}");

        $helper = $this->getHelper('question');

        while (true) {
            $line = $helper->ask($input, $output, new Question("<fg=green>❯</> "));
            if ($line === null) {
                break;
            }

            $line = trim($line);
            if ($line === '') {
                continue;
            }

            if (str_starts_with($line, '/')) {
                if (!$this->slash->handle($line, $history)) {
                    break;
                }
                $this->sessions->save($history, $sessionId);
                continue;
            }

            $this->runTurn($history, $line);
            $this->sessions->save($history, $sessionId);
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
