<?php

declare(strict_types=1);

namespace Sfcode\Tui;

use Sfcode\Agent\AgentLoop;
use Sfcode\Agent\MessageHistory;
use Sfcode\Permission\PermissionManager;
use Sfcode\Permission\PermissionMode;
use Sfcode\Skill\SkillLoader;
use Sfcode\Tui\Widget\HeaderWidget;
use Sfcode\Tui\Widget\OutputWidget;
use Sfcode\Tui\Widget\StatusBarWidget;
use Symfony\AI\Agent\Toolbox\Toolbox;
use Symfony\Component\Tui\Tui;

/**
 * Dispatches slash commands in TUI mode.
 *
 * Writes feedback into OutputWidget instead of SymfonyStyle. Slash commands
 * that would trigger an LLM call (/init, /compact) are not wired here yet —
 * they will land in a follow-up since they need to be wrapped in
 * EventLoop::queue() to avoid blocking the submit callback.
 */
final class TuiSlashHandler
{
    public function __construct(
        private readonly Tui $tui,
        private readonly OutputWidget $output,
        private readonly HeaderWidget $header,
        private readonly StatusBarWidget $statusBar,
        private readonly AgentLoop $agent,
        private readonly PermissionManager $permissions,
        private readonly Toolbox $toolbox,
        private readonly SkillLoader $skills,
    ) {
    }

    /**
     * @return bool false to stop the TUI, true otherwise
     */
    public function handle(string $line, MessageHistory $history): bool
    {
        [$cmd, $arg] = array_pad(explode(' ', trim($line), 2), 2, '');

        return match ($cmd) {
            '/help' => $this->help(),
            '/exit', '/quit' => false,
            '/clear' => $this->clear($history),
            '/auto' => $this->auto(),
            '/tools' => $this->tools(),
            '/cost' => $this->cost(),
            '/model' => $this->model($arg),
            '/skills' => $this->skills(),
            default => $this->unknown($cmd),
        };
    }

    private function help(): bool
    {
        $this->output->appendSystem(implode("\n", [
            'Available slash commands:',
            '  /help        — show this help',
            '  /exit /quit  — leave the session',
            '  /clear       — reset the context to an empty history',
            '  /auto        — switch to auto-allow mode for the session',
            '  /tools       — list tools and permission rules',
            '  /cost        — prompt / completion tokens consumed',
            '  /model <id>  — show or change the active model (e.g. gpt-5-mini)',
            '  /skills      — list loaded skills',
        ]));

        return true;
    }

    private function clear(MessageHistory $history): bool
    {
        $history->reset($this->agent->systemPrompt());
        $this->output->clear();
        $this->output->appendSystem('Context cleared.');
        $this->tui->requestRender();

        return true;
    }

    private function auto(): bool
    {
        $this->permissions->setMode(PermissionMode::Auto);
        $this->statusBar->setExtra('auto mode');
        $this->output->appendSystem('Auto mode enabled: every action will be allowed for this session.');
        $this->tui->requestRender();

        return true;
    }

    private function tools(): bool
    {
        $rules = $this->permissions->rules();
        $lines = ['Available tools:'];
        foreach ($this->toolbox->getTools() as $tool) {
            $name = $tool->getName();
            $rule = $rules[$name] ?? '—';
            $lines[] = \sprintf('  %-8s [%s]  %s', $name, $rule, $tool->getDescription());
        }
        $this->output->appendSystem(implode("\n", $lines));

        return true;
    }

    private function cost(): bool
    {
        $t = $this->agent->tokens();
        $total = $t['prompt'] + $t['completion'];
        $this->output->appendSystem(\sprintf(
            'Tokens: prompt %d, completion %d, total %d',
            $t['prompt'],
            $t['completion'],
            $total,
        ));

        return true;
    }

    private function model(string $arg): bool
    {
        if ('' === $arg) {
            $this->output->appendSystem('Current model: '.$this->agent->model());

            return true;
        }
        $this->agent->setModel($arg);
        $this->header->setModel($arg);
        $this->output->appendSystem("Model changed: {$arg}");
        $this->tui->requestRender();

        return true;
    }

    private function skills(): bool
    {
        $all = $this->skills->all();
        if ([] === $all) {
            $this->output->appendSystem('(no skill loaded)');

            return true;
        }
        $lines = ['Loaded skills:'];
        foreach ($all as $s) {
            $lines[] = "  {$s->name} — {$s->description}";
        }
        $this->output->appendSystem(implode("\n", $lines));

        return true;
    }

    private function unknown(string $cmd): bool
    {
        $this->output->appendError("Unknown slash command: {$cmd}. Type /help.");

        return true;
    }
}
