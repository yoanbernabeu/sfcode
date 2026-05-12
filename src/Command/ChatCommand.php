<?php

declare(strict_types=1);

namespace Sfcode\Command;

use Revolt\EventLoop;
use Sfcode\Agent\AgentLoop;
use Sfcode\Agent\MessageHistory;
use Sfcode\Permission\PermissionManager;
use Sfcode\Permission\PermissionMode;
use Sfcode\Session\SessionStore;
use Sfcode\Skill\SkillLoader;
use Sfcode\Tui\TuiPermissionRequester;
use Sfcode\Tui\TuiSlashHandler;
use Sfcode\Tui\TurnRunner;
use Sfcode\Tui\Widget\ActivityWidget;
use Sfcode\Tui\Widget\HeaderWidget;
use Sfcode\Tui\Widget\OutputWidget;
use Sfcode\Tui\Widget\PromptInputWidget;
use Sfcode\Tui\Widget\RootWidget;
use Sfcode\Tui\Widget\StatusBarWidget;
use Sfcode\Tui\Widget\WelcomeWidget;
use Symfony\AI\Agent\Toolbox\Toolbox;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Tui\Event\SubmitEvent;
use Symfony\Component\Tui\Style\Padding;
use Symfony\Component\Tui\Style\Style;
use Symfony\Component\Tui\Style\StyleSheet;
use Symfony\Component\Tui\Tui;
use Throwable;

/**
 * Main sfcode command: an agentic TUI session built on Symfony AI + Symfony TUI.
 *
 * Intentionally thin — its only job is to wire the UI components together and
 * manage their lifecycle. The business logic lives in:
 *  - {@see AgentLoop} for the agentic loop
 *  - {@see PermissionManager} for authorizations (via {@see TuiPermissionRequester})
 *  - {@see TuiSlashHandler} for the /xxx commands
 *  - {@see TurnRunner} for orchestrating a full turn inside the UI
 */
#[AsCommand(name: 'chat', description: 'Start an sfcode session (TUI mode)')]
final class ChatCommand extends Command
{
    public function __construct(
        private readonly AgentLoop $agent,
        private readonly PermissionManager $permissions,
        private readonly SessionStore $sessions,
        private readonly Toolbox $toolbox,
        private readonly SkillLoader $skillLoader,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $sessionId = date('Ymd-His');
        $history = new MessageHistory($this->agent->systemPrompt());

        $header = new HeaderWidget($sessionId, $this->agent->model());
        $outputWidget = new OutputWidget();
        $activity = new ActivityWidget();
        $promptInput = new PromptInputWidget();
        $statusBar = new StatusBarWidget();
        $statusBar->setExtra('confirmations on');
        $root = new RootWidget($header, $outputWidget, $activity, $promptInput, $statusBar);

        $outputWidget->add($this->buildWelcome($sessionId));

        $tui = new Tui($this->buildStylesheet());
        $tui->add($root);
        $tui->setFocus($promptInput);

        $this->permissions->setRequester(new TuiPermissionRequester($tui, $outputWidget, $promptInput));

        $slash = new TuiSlashHandler(
            $tui,
            $outputWidget,
            $header,
            $statusBar,
            $this->agent,
            $this->permissions,
            $this->toolbox,
            $this->skillLoader,
        );

        $turnRunner = new TurnRunner(
            $tui,
            $outputWidget,
            $activity,
            $header,
            $statusBar,
            $this->agent,
            $this->sessions,
        );

        $this->installSignalHandlers($tui);

        $permissions = $this->permissions;
        $statusLabel = static fn (): string => PermissionMode::Auto === $permissions->mode()
            ? 'auto mode'
            : 'confirmations on';

        $busy = false;
        $sessions = $this->sessions;

        $promptInput->onSubmit(static function (SubmitEvent $event) use (
            $promptInput,
            $tui,
            $slash,
            $turnRunner,
            $history,
            $sessionId,
            $sessions,
            $statusLabel,
            &$busy,
        ): void {
            if ($busy) {
                return; // A turn is already running, ignore.
            }

            $value = trim($event->getValue());
            $promptInput->setValue('');

            if ('' === $value) {
                return;
            }

            if (str_starts_with($value, '/')) {
                if (!$slash->handle($value, $history)) {
                    $tui->stop();

                    return;
                }
                try {
                    $sessions->save($history, $sessionId);
                } catch (Throwable) {
                    // Best-effort save on slash, safely ignored.
                }

                return;
            }

            $turnRunner->run($value, $history, $sessionId, $statusLabel, $busy);
        });

        $tui->run();

        return Command::SUCCESS;
    }

    private function buildWelcome(string $sessionId): WelcomeWidget
    {
        $user = $_ENV['USER'] ?? get_current_user() ?: 'there';
        $cwd = getcwd() ?: '.';
        $cwdShort = $this->shortenHomePath($cwd);

        return new WelcomeWidget(
            version: '0.1.0',
            userName: (string) $user,
            modelLine: $this->agent->model().' • session '.$sessionId,
            accountLine: $this->resolveAccountLine(),
            cwd: $cwdShort,
            tips: [
                'Run /help to see every available slash command.',
                'Drop SKILL.md files into .sfcode/skills/ to extend the agent.',
            ],
            whatsNew: [
                'Symfony TUI: live streaming Markdown with a per-iteration spinner.',
                'Async HTTP via amphp: instant Ctrl+C even mid-request.',
                'Modal permission overlay before any write/edit/bash call.',
            ],
        );
    }

    private function resolveAccountLine(): string
    {
        $provider = strtolower($_ENV['SFCODE_PROVIDER'] ?? 'openai');
        if ('ollama' === $provider) {
            return 'Ollama @ '.($_ENV['OLLAMA_URL'] ?? 'http://localhost:11434');
        }

        return 'OpenAI · '.$this->agent->model();
    }

    private function shortenHomePath(string $path): string
    {
        $home = $_SERVER['HOME'] ?? '';
        if ('' !== $home && str_starts_with($path, $home)) {
            return '~'.substr($path, \strlen($home));
        }

        return $path;
    }

    private function buildStylesheet(): StyleSheet
    {
        $padX = Padding::xy(1, 0);
        $padAll = Padding::all(1);

        return new StyleSheet([
            HeaderWidget::class => new Style(padding: $padX),
            StatusBarWidget::class => new Style(padding: $padX),
            OutputWidget::class => new Style(padding: $padAll),
            PromptInputWidget::class => new Style(padding: $padX),
        ]);
    }

    /**
     * Real-time Ctrl+C handling powered by the async event loop (AmpHttpClient).
     *
     * With an async HTTP client the Revolt event loop keeps spinning during
     * LLM requests → SIGINT is dispatched immediately.
     *
     * Mechanism:
     *  - Tui puts the terminal in `stty raw -echo` (disables ISIG)
     *  - We restore `stty isig` via defer/repeat so Ctrl+C generates SIGINT
     *  - EventLoop::onSignal(SIGINT) stops Tui gracefully
     *  - register_shutdown_function always restores the terminal as a safety net
     */
    private function installSignalHandlers(Tui $tui): void
    {
        $origStty = trim((string) @shell_exec('stty -g 2>/dev/null'));
        register_shutdown_function(static function () use ($origStty): void {
            if ('' !== $origStty) {
                @shell_exec('stty '.escapeshellarg($origStty).' 2>/dev/null');
            } else {
                @shell_exec('stty sane 2>/dev/null');
            }
            fwrite(\STDOUT, "\x1b[?25h\x1b[?2004l\x1b[<u");
        });

        EventLoop::defer(static function (): void {
            @shell_exec('stty isig 2>/dev/null');
        });
        EventLoop::repeat(1.0, static function (): void {
            @shell_exec('stty isig 2>/dev/null');
        });

        EventLoop::onSignal(\SIGINT, static function () use ($tui): void {
            $tui->stop();
        });
    }
}
