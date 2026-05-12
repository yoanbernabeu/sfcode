<?php

declare(strict_types=1);

namespace Sfcode;

use Sfcode\Agent\AgentLoop;
use Sfcode\Permission\PermissionManager;
use Sfcode\Permission\PermissionMode;
use Sfcode\Platform\PlatformFactory;
use Sfcode\Prompt\SystemPromptBuilder;
use Sfcode\Session\SessionStore;
use Sfcode\Skill\SkillLoader;
use Sfcode\Tool\BashTool;
use Sfcode\Tool\EditTool;
use Sfcode\Tool\GlobTool;
use Sfcode\Tool\LsTool;
use Sfcode\Tool\ReadTool;
use Sfcode\Tool\SkillTool;
use Sfcode\Tool\WriteTool;
use Symfony\AI\Agent\Toolbox\Toolbox;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\Component\Console\ConsoleBundle;
use Symfony\Component\DependencyInjection\Kernel\AbstractKernel;
use Symfony\Component\DependencyInjection\Kernel\KernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

/**
 * Standard Symfony 8.1 DI kernel.
 *
 * - ConsoleBundle: auto-registers #[AsCommand] services and wires Toolbox via DI.
 * - autowire + autoconfigure globally for the whole Sfcode\ namespace.
 * - Special cases (factories, dynamic args) declared explicitly below.
 */
final class Kernel extends AbstractKernel
{
    use KernelTrait;

    private function getBundlesDefinition(): array
    {
        return [
            ConsoleBundle::class => ['all' => true],
        ];
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $services = $container->services()
            ->defaults()
            ->autowire()
            ->autoconfigure();

        // Auto-load everything under Sfcode\ — exclude what isn't a service.
        $services->load('Sfcode\\', __DIR__.'/')
            ->exclude([
                __DIR__.'/Kernel.php',
                __DIR__.'/Agent/MessageHistory.php',           // instantiated per turn
                __DIR__.'/Permission/PermissionMode.php',      // enum
                __DIR__.'/Permission/PermissionRequester.php', // interface
                __DIR__.'/Skill/Skill.php',                    // value object
                __DIR__.'/Tui/Widget',                         // widgets instantiated on demand
                __DIR__.'/Tui/TuiPermissionRequester.php',     // instantiated by ChatCommand with runtime deps
                __DIR__.'/Tui/TuiSlashHandler.php',            // idem
                __DIR__.'/Tui/TurnRunner.php',                 // idem
            ]);

        // Tools: tagged so Toolbox can collect them.
        foreach ([ReadTool::class, WriteTool::class, EditTool::class, BashTool::class, LsTool::class, GlobTool::class, SkillTool::class] as $tool) {
            $services->set($tool)->tag('sfcode.tool');
        }

        // Toolbox receives the iterable of tagged tools.
        $services->set(Toolbox::class)
            ->args([tagged_iterator('sfcode.tool')]);

        // PlatformInterface via factory (OpenAI/Ollama, picked by SFCODE_PROVIDER).
        $services->set(PlatformInterface::class)
            ->factory([service(PlatformFactory::class), 'create']);

        // PermissionManager: initial mode Default_.
        $services->set(PermissionManager::class)
            ->args([PermissionMode::Default_]);

        // SkillLoader: cascade project (cwd) > user (HOME).
        $services->set(SkillLoader::class)
            ->args([[
                (getcwd() ?: '.').'/.sfcode/skills',
                ($_SERVER['HOME'] ?? '~').'/.sfcode/skills',
            ]]);

        // SessionStore: .sfcode/sessions/ in the current working directory.
        $services->set(SessionStore::class)
            ->args([(getcwd() ?: '.').'/.sfcode/sessions']);

        // SystemPromptBuilder: template path.
        $services->set(SystemPromptBuilder::class)
            ->args([
                $this->getProjectDir().'/prompts/system.txt',
                service(SkillLoader::class),
            ]);

        // AgentLoop: model name resolved from SFCODE_MODEL (default depends on provider).
        $services->set(AgentLoop::class)
            ->args([
                service(PlatformInterface::class),
                service(Toolbox::class),
                service(PermissionManager::class),
                service(SystemPromptBuilder::class),
                PlatformFactory::modelFromEnv(),
            ]);
    }
}
