<?php

declare(strict_types=1);

namespace Sfcode\Command;

use Sfcode\Console\Renderer;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Chapitre 2 : one-shot LLM, sans tools, sans boucle.
 * On envoie un prompt, on affiche la réponse, terminé.
 */
#[AsCommand(name: 'chat', description: 'Démarre une session sfcode')]
final class ChatCommand extends Command
{
    public function __construct(
        private readonly PlatformInterface $platform,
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

        $model = $_ENV['SFCODE_MODEL'] ?? 'gpt-5-mini';
        $systemPrompt = file_get_contents($this->projectDir . '/prompts/system.txt');

        $userPrompt = $input->getArgument('prompt') ?? $io->ask('❯');
        if ($userPrompt === null || $userPrompt === '') {
            return Command::SUCCESS;
        }

        $messages = new MessageBag(
            Message::forSystem($systemPrompt),
            Message::ofUser($userPrompt),
        );

        $result = $this->platform->invoke($model, $messages)->getResult();
        $this->renderer->assistant((string) $result->getContent());

        return Command::SUCCESS;
    }
}
