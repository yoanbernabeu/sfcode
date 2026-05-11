<?php

declare(strict_types=1);

namespace Sfcode;

use Sfcode\Agent\AgentLoop;
use Sfcode\Command\ChatCommand;
use Sfcode\Console\Renderer;
use Sfcode\Permission\PermissionManager;
use Sfcode\Permission\PermissionMode;
use Sfcode\Prompt\SystemPromptBuilder;
use Sfcode\Session\SessionStore;
use Sfcode\Skill\SkillLoader;
use Sfcode\Slash\SlashRegistry;
use Sfcode\Tool\BashTool;
use Sfcode\Tool\EditTool;
use Sfcode\Tool\GlobTool;
use Sfcode\Tool\LsTool;
use Sfcode\Tool\ReadTool;
use Sfcode\Tool\SkillTool;
use Sfcode\Tool\WriteTool;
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

            PermissionManager::class => new PermissionManager(
                $this->get(Renderer::class),
                PermissionMode::Default_,
            ),

            SkillLoader::class => new SkillLoader([
                (getcwd() ?: '.') . '/.sfcode/skills',                            // project
                ($_SERVER['HOME'] ?? '~') . '/.sfcode/skills',                    // user
            ]),

            SystemPromptBuilder::class => new SystemPromptBuilder(
                $this->projectDir . '/prompts/system.txt',
                $this->get(SkillLoader::class),
            ),

            SessionStore::class => new SessionStore(
                (getcwd() ?: '.') . '/.sfcode/sessions',
            ),

            Toolbox::class => new Toolbox([
                new ReadTool(),
                new WriteTool(),
                new EditTool(),
                new BashTool(),
                new LsTool(),
                new GlobTool(),
                new SkillTool($this->get(SkillLoader::class)),
            ]),

            AgentLoop::class => new AgentLoop(
                $this->get(PlatformInterface::class),
                $this->get(Toolbox::class),
                $this->get(PermissionManager::class),
                $this->get(SystemPromptBuilder::class),
                $this->get(Renderer::class),
                $_ENV['SFCODE_MODEL'] ?? 'gpt-5-mini',
            ),

            SlashRegistry::class => new SlashRegistry($this),

            ChatCommand::class => new ChatCommand(
                $this->get(AgentLoop::class),
                $this->get(SlashRegistry::class),
                $this->get(SessionStore::class),
                $this->get(Renderer::class),
            ),

            default => throw new \RuntimeException("Service inconnu dans le kernel : {$id}"),
        };
    }
}
