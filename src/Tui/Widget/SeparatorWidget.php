<?php

declare(strict_types=1);

namespace Sfcode\Tui\Widget;

use Symfony\Component\Tui\Render\RenderContext;
use Symfony\Component\Tui\Style\Style;
use Symfony\Component\Tui\Widget\AbstractWidget;

/**
 * Single-line horizontal divider, styled dim. Used to frame the input area
 * the way Claude Code does (one line above, one below the prompt).
 */
final class SeparatorWidget extends AbstractWidget
{
    private readonly Style $style;

    public function __construct()
    {
        $this->style = new Style(dim: true);
    }

    public function render(RenderContext $context): array
    {
        return [$this->style->apply(str_repeat('─', max(1, $context->getColumns())))];
    }
}
