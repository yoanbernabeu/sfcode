<?php

declare(strict_types=1);

namespace Sfcode\Tui\Widget;

use Symfony\Component\Tui\Render\RenderContext;
use Symfony\Component\Tui\Style\Style;
use Symfony\Component\Tui\Widget\AbstractWidget;

/**
 * Bottom status bar: keyboard hints and permission/mode indicator.
 */
final class StatusBarWidget extends AbstractWidget
{
    private readonly Style $styleHint;
    private string $extra = '';

    public function __construct()
    {
        $this->styleHint = new Style(dim: true);
    }

    public function setExtra(string $extra): void
    {
        if ($this->extra !== $extra) {
            $this->extra = $extra;
            $this->invalidate();
        }
    }

    public function render(RenderContext $context): array
    {
        $base = 'Enter to send • Ctrl+C to quit • / for commands';
        $line = '' !== $this->extra ? $base.'   |   '.$this->extra : $base;

        return [$this->styleHint->apply($line)];
    }
}
