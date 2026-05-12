<?php

declare(strict_types=1);

namespace Sfcode\Tui\Widget;

use Symfony\Component\Tui\Render\RenderContext;
use Symfony\Component\Tui\Style\Style;
use Symfony\Component\Tui\Widget\AbstractWidget;

/**
 * Two-line live activity banner.
 *  - Line 1: global state    (thinking / responding / error)
 *  - Line 2: last tool call  (persists until a new one runs).
 *
 * Both pieces of information coexist permanently. Tool calls no longer flash
 * by because they own line 2 while line 1 cycles back to "thinking".
 *
 * When idle (before or after a turn) we render two blank lines to preserve
 * the reserved height and keep the input from jumping up and down.
 */
final class ActivityWidget extends AbstractWidget
{
    private string $stateIcon = '';
    private string $stateLabel = '';
    private string $toolIcon = '';
    private string $toolLabel = '';
    private bool $isError = false;

    private readonly Style $styleState;
    private readonly Style $styleTool;
    private readonly Style $styleError;
    private readonly Style $styleIdle;

    public function __construct()
    {
        $this->styleState = new Style(color: 'cyan');
        $this->styleTool = new Style(color: 'bright_black', dim: true);
        $this->styleError = new Style(color: 'bright_red');
        $this->styleIdle = new Style(dim: true);
    }

    public function clear(): void
    {
        if ('' === $this->stateIcon && '' === $this->toolIcon && !$this->isError) {
            return;
        }
        $this->stateIcon = '';
        $this->stateLabel = '';
        $this->toolIcon = '';
        $this->toolLabel = '';
        $this->isError = false;
        $this->invalidate();
    }

    public function thinking(): void
    {
        $this->setState('◐', 'Thinking…', false);
    }

    public function responding(): void
    {
        $this->setState('●', 'Responding…', false);
    }

    public function error(string $message): void
    {
        $this->setState('⨯', $message, true);
    }

    public function toolCall(string $name, string $summary): void
    {
        $label = '' === $summary ? $name : "{$name}({$summary})";
        if ('⏵' !== $this->toolIcon || $this->toolLabel !== $label) {
            $this->toolIcon = '⏵';
            $this->toolLabel = $label;
            $this->invalidate();
        }
    }

    private function setState(string $icon, string $label, bool $isError): void
    {
        if ($this->stateIcon !== $icon || $this->stateLabel !== $label || $this->isError !== $isError) {
            $this->stateIcon = $icon;
            $this->stateLabel = $label;
            $this->isError = $isError;
            $this->invalidate();
        }
    }

    public function render(RenderContext $context): array
    {
        $idle = '' === $this->stateIcon && '' === $this->toolIcon;
        if ($idle) {
            return [$this->styleIdle->apply(' '), $this->styleIdle->apply(' ')];
        }

        $stateLine = '' === $this->stateIcon
            ? $this->styleIdle->apply(' ')
            : ($this->isError ? $this->styleError : $this->styleState)
                ->apply($this->stateIcon.' '.$this->stateLabel);

        $toolLine = '' === $this->toolIcon
            ? $this->styleIdle->apply(' ')
            : $this->styleTool->apply($this->toolIcon.' '.$this->toolLabel);

        return [$stateLine, $toolLine];
    }
}
