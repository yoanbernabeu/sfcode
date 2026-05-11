<?php

declare(strict_types=1);

namespace Sfcode;

use Sfcode\Agent\AgentLoop;
use Sfcode\Command\ChatCommand;
use Sfcode\Console\Renderer;
use Sfcode\Tool\TimeTool;
use Symfony\AI\Agent\Toolbox\Toolbox;
use Symfony\AI\Platform\Bridge\OpenAi\PlatformFactory;
use Symfony\AI\Platform\PlatformInterface;

/**
 * Conteneur DI manuel et léger.
 */
final class Kernel
{
    /** @var array<class-string, object> */
    private array $services = [];

    public function __construct(public readonly string $projectDir)
    {
    }

    /**
     * @template T of object
     * @param class-string<T> $id
     * @return T
     */
    public function get(string $id): object
    {
        /** @var T */
        return $this->services[$id] ??= $this->build($id);
    }

    private function build(string $id): object
    {
        return match ($id) {
            PlatformInterface::class => PlatformFactory::create(
                $_ENV['OPENAI_API_KEY']
                    ?? throw new \RuntimeException('OPENAI_API_KEY manquante dans .env.local')
            ),

            Renderer::class => new Renderer(),

            // Au chapitre 3, on n'a qu'un seul tool factice : TimeTool.
            // Il disparaîtra au chapitre 4 au profit des 6 vrais tools.
            Toolbox::class => new Toolbox([
                new TimeTool(),
            ]),

            AgentLoop::class => new AgentLoop(
                $this->get(PlatformInterface::class),
                $this->get(Toolbox::class),
                $this->get(Renderer::class),
                $_ENV['SFCODE_MODEL'] ?? 'gpt-5-mini',
            ),

            ChatCommand::class => new ChatCommand(
                $this->get(AgentLoop::class),
                $this->get(Renderer::class),
                $this->projectDir,
            ),

            default => throw new \RuntimeException("Service inconnu dans le kernel : {$id}"),
        };
    }
}
