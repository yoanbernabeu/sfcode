<?php

declare(strict_types=1);

namespace Sfcode;

use Sfcode\Command\ChatCommand;
use Sfcode\Console\Renderer;
use Symfony\AI\Platform\Bridge\OpenAi\PlatformFactory;
use Symfony\AI\Platform\PlatformInterface;

/**
 * Conteneur DI manuel et léger.
 *
 * On évite volontairement Symfony Full pour rester proche du métal :
 * chaque service est instancié à la demande via `get()`. C'est suffisant
 * pour un CLI de cette taille et ça reste très lisible à l'écran.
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

            ChatCommand::class => new ChatCommand(
                $this->get(PlatformInterface::class),
                $this->get(Renderer::class),
                $this->projectDir,
            ),

            default => throw new \RuntimeException("Service inconnu dans le kernel : {$id}"),
        };
    }
}
