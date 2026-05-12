<?php

declare(strict_types=1);

namespace Sfcode\Tui\Widget;

use Symfony\Component\Tui\Style\Style;
use Symfony\Component\Tui\Widget\ContainerWidget;
use Symfony\Component\Tui\Widget\TextWidget;

/**
 * Scrollable vertical container holding the conversation history.
 *
 * Each message is a child widget. Assistant messages are streamed as
 * MarkdownWidget by the TurnRunner; this widget only exposes a simple
 * API to append entries by role.
 */
final class OutputWidget extends ContainerWidget
{
    private readonly Style $styleUser;
    private readonly Style $styleAssistant;
    private readonly Style $styleTool;
    private readonly Style $styleError;
    private readonly Style $styleSystem;

    public function __construct()
    {
        // Intentionally NOT expandVertically: the output takes its natural
        // height so the prompt input stays "as high as possible" while there
        // is room above. The Tui screen writer auto-scrolls to keep the
        // bottom-most content visible once the viewport overflows.
        $this->styleUser = new Style(color: 'bright_white', bold: true);
        $this->styleAssistant = new Style(color: 'white');
        $this->styleTool = new Style(color: 'cyan', dim: true);
        $this->styleError = new Style(color: 'bright_red', bold: true);
        $this->styleSystem = new Style(dim: true, italic: true);
    }

    public function appendUser(string $text): void
    {
        $this->add(new TextWidget($this->styleUser->apply('❯ ').$this->styleUser->apply($text)));
    }

    public function appendAssistant(string $text): void
    {
        $this->add(new TextWidget($this->styleAssistant->apply('● '.$text)));
    }

    public function appendToolCall(string $toolName, string $args): void
    {
        $this->add(new TextWidget($this->styleTool->apply("  ⏵ {$toolName}({$args})")));
    }

    public function appendError(string $text): void
    {
        $this->add(new TextWidget($this->styleError->apply('⨯ '.$text)));
    }

    public function appendSystem(string $text): void
    {
        $this->add(new TextWidget($this->styleSystem->apply($text)));
    }
}
