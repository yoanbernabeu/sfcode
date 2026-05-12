<?php

declare(strict_types=1);

namespace Sfcode\Tui\Widget;

use Closure;
use Symfony\Component\Tui\Input\Key;
use Symfony\Component\Tui\Render\RenderContext;
use Symfony\Component\Tui\Style\Style;
use Symfony\Component\Tui\Widget\AbstractWidget;
use Symfony\Component\Tui\Widget\FocusableInterface;
use Symfony\Component\Tui\Widget\FocusableTrait;
use Symfony\Component\Tui\Widget\KeybindingsTrait;

/**
 * Modal widget injected into the output to confirm a risky tool call
 * (write/edit/bash) before it is executed.
 *
 * Captures y / n / a / Enter / Esc and notifies via onAnswer(Closure):
 *  - y / Enter → 'allow'        (allow this single call)
 *  - n / Esc   → 'deny'         (reject it)
 *  - a         → 'allow_always' (switch the session to Auto mode)
 */
final class PermissionPromptWidget extends AbstractWidget implements FocusableInterface
{
    use FocusableTrait;
    use KeybindingsTrait;

    /** @var (Closure(string): void)|null */
    private ?Closure $onAnswer = null;

    private readonly Style $styleBox;
    private readonly Style $styleQuestion;
    private readonly Style $styleHint;
    private readonly Style $styleArgs;

    /**
     * @param array<string, mixed> $args
     */
    public function __construct(
        private readonly string $toolName,
        private readonly array $args,
    ) {
        $this->styleBox = new Style(color: 'bright_yellow', bold: true);
        $this->styleQuestion = new Style(color: 'bright_white', bold: true);
        $this->styleHint = new Style(dim: true);
        $this->styleArgs = new Style(color: 'cyan');
    }

    /**
     * @param Closure(string): void $callback Called with 'allow' | 'deny' | 'allow_always'
     */
    public function onAnswer(Closure $callback): void
    {
        $this->onAnswer = $callback;
    }

    public function handleInput(string $data): void
    {
        $answer = match (true) {
            'y' === $data || 'Y' === $data || Key::ENTER === $data => 'allow',
            'a' === $data || 'A' === $data => 'allow_always',
            'n' === $data || 'N' === $data || Key::ESCAPE === $data => 'deny',
            default => null,
        };

        if (null === $answer) {
            return;
        }

        $callback = $this->onAnswer;
        $this->onAnswer = null; // don't fire twice
        if (null !== $callback) {
            $callback($answer);
        }
    }

    public function render(RenderContext $context): array
    {
        $width = max(20, $context->getColumns());

        $argsPreview = json_encode($this->args, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
        if (false === $argsPreview) {
            $argsPreview = '{…}';
        }

        // Question line layout: "  Allow {tool}({args}) ?"
        // Compute the max width available for the args preview so the whole
        // line never exceeds the terminal width (avoids Tui RenderException).
        $fixedWidth = 2 + 6 + mb_strlen($this->toolName) + 1 + 1 + 2; // "  Allow " + "(" + ")" + " ?"
        $maxArgs = max(10, $width - $fixedWidth);
        if (mb_strlen($argsPreview) > $maxArgs) {
            $argsPreview = mb_substr($argsPreview, 0, $maxArgs - 1).'…';
        }

        $bar = str_repeat('━', $width);
        $hint = '  [Y]es / [N]o / [A]uto (whole session)   ·   Enter = yes, Esc = no';
        if (mb_strlen($hint) > $width) {
            $hint = mb_substr($hint, 0, $width - 1).'…';
        }

        return [
            $this->styleBox->apply($bar),
            $this->styleQuestion->apply('  Allow ').$this->styleArgs->apply($this->toolName.'('.$argsPreview.')').$this->styleQuestion->apply(' ?'),
            $this->styleHint->apply($hint),
            $this->styleBox->apply($bar),
        ];
    }
}
