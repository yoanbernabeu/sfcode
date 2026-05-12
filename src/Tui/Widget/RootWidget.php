<?php

declare(strict_types=1);

namespace Sfcode\Tui\Widget;

use Symfony\Component\Tui\Widget\ContainerWidget;

/**
 * Root container stacking the vertical zones of the sfcode app.
 *
 * Layout (top to bottom):
 *   header (1 line)
 *   output (expands to fill available height)
 *   activity (2 lines)
 *   separator ─────
 *   prompt input (1 line)
 *   separator ─────
 *   status bar (1 line)
 *
 * The two separators frame the input visually, in the spirit of Claude Code's
 * boot screen. ContainerWidget defaults to vertical direction, so no explicit
 * setting is needed.
 */
final class RootWidget extends ContainerWidget
{
    public function __construct(
        public readonly HeaderWidget $header,
        public readonly OutputWidget $output,
        public readonly ActivityWidget $activity,
        public readonly PromptInputWidget $input,
        public readonly StatusBarWidget $statusBar,
    ) {
        $this->expandVertically(true);
        $this->add($header);
        $this->add($output);
        $this->add($activity);
        $this->add(new SeparatorWidget());
        $this->add($input);
        $this->add(new SeparatorWidget());
        $this->add($statusBar);
    }
}
