<?php

declare(strict_types=1);

namespace Sfcode\Tui\Widget;

use Symfony\Component\Tui\Render\RenderContext;
use Symfony\Component\Tui\Style\Style;
use Symfony\Component\Tui\Widget\AbstractWidget;

/**
 * Header bar: sfcode • session • model • tokens.
 * Single line, static unless mutated through the public setters.
 */
final class HeaderWidget extends AbstractWidget
{
    private readonly Style $styleBrand;
    private readonly Style $styleSep;
    private readonly Style $styleInfo;

    public function __construct(
        private string $sessionId = '',
        private string $model = '',
        private int $promptTokens = 0,
        private int $completionTokens = 0,
    ) {
        $this->styleBrand = new Style(color: 'bright_green', bold: true);
        $this->styleSep = new Style(dim: true);
        $this->styleInfo = new Style(color: 'white');
    }

    public function setSession(string $sessionId): void
    {
        if ($this->sessionId !== $sessionId) {
            $this->sessionId = $sessionId;
            $this->invalidate();
        }
    }

    public function setModel(string $model): void
    {
        if ($this->model !== $model) {
            $this->model = $model;
            $this->invalidate();
        }
    }

    public function setTokens(int $prompt, int $completion): void
    {
        if ($this->promptTokens !== $prompt || $this->completionTokens !== $completion) {
            $this->promptTokens = $prompt;
            $this->completionTokens = $completion;
            $this->invalidate();
        }
    }

    public function render(RenderContext $context): array
    {
        $sep = $this->styleSep->apply(' • ');
        $brand = $this->styleBrand->apply('sfcode');
        $parts = [$brand];

        if ('' !== $this->sessionId) {
            $parts[] = $this->styleInfo->apply('session '.$this->sessionId);
        }
        if ('' !== $this->model) {
            $parts[] = $this->styleInfo->apply($this->model);
        }
        $totalTokens = $this->promptTokens + $this->completionTokens;
        if ($totalTokens > 0) {
            $parts[] = $this->styleInfo->apply($totalTokens.'t');
        }

        return [implode($sep, $parts)];
    }
}
