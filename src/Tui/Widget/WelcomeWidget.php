<?php

declare(strict_types=1);

namespace Sfcode\Tui\Widget;

use Symfony\Component\Tui\Ansi\AnsiUtils;
use Symfony\Component\Tui\Render\RenderContext;
use Symfony\Component\Tui\Style\Style;
use Symfony\Component\Tui\Widget\AbstractWidget;

/**
 * Welcome banner shown when the session starts.
 *
 * Two-column layout inside a rounded border, in the spirit of Claude Code's
 * boot screen:
 *  - left column: small mascot + session metadata (model, account, cwd)
 *  - right column: tips for getting started and the "what's new" section
 */
final class WelcomeWidget extends AbstractWidget
{
    /**
     * Pixel-art-ish mascot drawn with Unicode block characters. Kept narrow
     * (5 cols, 4 rows) so the left column stays compact on small terminals.
     *
     * @var list<string>
     */
    private const array MASCOT = [
        ' ▄▄▄ ',
        '▐███▌',
        '▐▀▀▀▌',
        ' ▀ ▀ ',
    ];

    private readonly Style $styleBorder;
    private readonly Style $styleTitle;
    private readonly Style $styleSection;
    private readonly Style $styleText;
    private readonly Style $styleDim;
    private readonly Style $styleMascot;
    private readonly Style $styleAccent;

    /**
     * @param list<string> $tips
     * @param list<string> $whatsNew
     */
    public function __construct(
        private readonly string $version,
        private readonly string $userName,
        private readonly string $modelLine,
        private readonly string $accountLine,
        private readonly string $cwd,
        private readonly array $tips,
        private readonly array $whatsNew,
    ) {
        $this->styleBorder = new Style(color: 'yellow', dim: true);
        $this->styleTitle = new Style(color: 'yellow', bold: true);
        $this->styleSection = new Style(color: 'yellow', bold: true);
        $this->styleText = new Style(color: 'white');
        $this->styleDim = new Style(dim: true);
        $this->styleMascot = new Style(color: 'bright_yellow');
        $this->styleAccent = new Style(color: 'bright_white', bold: true);
    }

    /**
     * @return list<string>
     */
    public function render(RenderContext $context): array
    {
        $width = max(50, $context->getColumns());
        $inner = $width - 4; // 2 chars border + 1 pad each side
        $leftWidth = (int) min(34, max(20, (int) floor($inner * 0.34)));
        $gutter = 3;
        $rightWidth = $inner - $leftWidth - $gutter;

        $left = $this->buildLeftColumn($leftWidth);
        $right = $this->buildRightColumn($rightWidth);

        $rows = max(\count($left), \count($right));
        $lines = [];

        // Top border with embedded title: ╭─{title}─...─╮
        // Total visible width = 1 (╭) + 1 (─) + titleVisible + remaining + 1 (╮)
        $title = ' '.$this->styleTitle->apply('sfcode v'.$this->version).' ';
        $titleVisible = AnsiUtils::visibleWidth($title);
        $remaining = max(0, $width - 3 - $titleVisible);
        $lines[] = $this->styleBorder->apply('╭─').$title.$this->styleBorder->apply(str_repeat('─', $remaining).'╮');

        // Spacer line under the title.
        $lines[] = $this->styleBorder->apply('│').str_repeat(' ', $width - 2).$this->styleBorder->apply('│');

        // Body rows.
        for ($i = 0; $i < $rows; ++$i) {
            $leftCell = $left[$i] ?? '';
            $rightCell = $right[$i] ?? '';
            $lines[] = $this->styleBorder->apply('│ ')
                .$this->padRight($leftCell, $leftWidth)
                .str_repeat(' ', $gutter)
                .$this->padRight($rightCell, $rightWidth)
                .' '.$this->styleBorder->apply('│');
        }

        $lines[] = $this->styleBorder->apply('│').str_repeat(' ', $width - 2).$this->styleBorder->apply('│');
        $lines[] = $this->styleBorder->apply('╰'.str_repeat('─', $width - 2).'╯');

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function buildLeftColumn(int $width): array
    {
        $welcome = $this->styleAccent->apply('Welcome back '.$this->userName.'!');

        $lines = [];
        $lines[] = $this->centerInColumn($welcome, $width);
        $lines[] = '';
        foreach (self::MASCOT as $row) {
            $lines[] = $this->centerInColumn($this->styleMascot->apply($row), $width);
        }
        $lines[] = '';
        $lines[] = $this->styleText->apply($this->modelLine);
        $lines[] = $this->styleDim->apply($this->accountLine);
        $lines[] = $this->styleDim->apply($this->cwd);

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function buildRightColumn(int $width): array
    {
        $lines = [];

        $lines[] = $this->styleSection->apply('Tips for getting started');
        foreach ($this->tips as $tip) {
            foreach ($this->wrap($tip, $width) as $row) {
                $lines[] = $this->styleText->apply($row);
            }
        }

        $lines[] = '';
        $lines[] = $this->styleSection->apply("What's new");
        foreach ($this->whatsNew as $entry) {
            foreach ($this->wrap($entry, $width) as $row) {
                $lines[] = $this->styleText->apply($row);
            }
        }

        return $lines;
    }

    private function padRight(string $cell, int $width): string
    {
        $visible = AnsiUtils::visibleWidth($cell);
        if ($visible >= $width) {
            return AnsiUtils::truncateToWidth($cell, $width);
        }

        return $cell.str_repeat(' ', $width - $visible);
    }

    private function centerInColumn(string $cell, int $width): string
    {
        $visible = AnsiUtils::visibleWidth($cell);
        if ($visible >= $width) {
            return AnsiUtils::truncateToWidth($cell, $width);
        }
        $padTotal = $width - $visible;
        $padLeft = (int) floor($padTotal / 2);

        return str_repeat(' ', $padLeft).$cell.str_repeat(' ', $padTotal - $padLeft);
    }

    /**
     * Wrap a plain (already-styled) text to a given column width. We only
     * support unstyled plain text here — wrapping ANSI sequences requires
     * AnsiUtils which is overkill for the short snippets shown in this box.
     *
     * @return list<string>
     */
    private function wrap(string $text, int $width): array
    {
        if ($width < 10) {
            return [$text];
        }
        $wrapped = wordwrap($text, $width, "\n", true);

        /** @var list<string> $out */
        $out = explode("\n", $wrapped);

        return $out;
    }
}
