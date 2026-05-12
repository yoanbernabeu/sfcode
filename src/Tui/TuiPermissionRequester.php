<?php

declare(strict_types=1);

namespace Sfcode\Tui;

use Revolt\EventLoop;
use Sfcode\Permission\PermissionRequester;
use Sfcode\Tui\Widget\OutputWidget;
use Sfcode\Tui\Widget\PermissionPromptWidget;
use Symfony\Component\Tui\Tui;
use Symfony\Component\Tui\Widget\AbstractWidget;

/**
 * Asks for user confirmation through a TUI overlay.
 *
 * PermissionManager::ask() is called synchronously from AgentLoop. We suspend
 * the current Revolt fiber while the user answers; the TUI keeps running and
 * the widget captures input.
 *
 * Once the answer is received we remove the widget, hand focus back to the
 * main input and resume the fiber so the agentic loop continues.
 */
final class TuiPermissionRequester implements PermissionRequester
{
    public function __construct(
        private readonly Tui $tui,
        private readonly OutputWidget $output,
        private readonly AbstractWidget $focusOnReturn,
    ) {
    }

    public function request(string $tool, array $args): string
    {
        $prompt = new PermissionPromptWidget($tool, $args);
        $this->output->add($prompt);
        $this->tui->setFocus($prompt);
        $this->tui->requestRender();

        $suspension = EventLoop::getSuspension();
        $prompt->onAnswer(static function (string $answer) use ($suspension): void {
            $suspension->resume($answer);
        });

        /** @var 'allow'|'deny'|'allow_always' $answer */
        $answer = $suspension->suspend();

        $this->output->remove($prompt);
        $this->tui->setFocus($this->focusOnReturn);
        $this->tui->requestRender();

        return $answer;
    }
}
