<?php

declare(strict_types=1);

namespace Sfcode\Tui\Widget;

use Symfony\Component\Tui\Input\Key;
use Symfony\Component\Tui\Widget\InputWidget;
use Symfony\Component\Tui\Widget\QuitableTrait;

/**
 * Enhanced InputWidget: sfcode prompt + Ctrl+C capture to quit.
 *
 * Everything else (cursor, paste, undo, …) is inherited from the native
 * InputWidget.
 */
final class PromptInputWidget extends InputWidget
{
    use QuitableTrait;

    public function __construct()
    {
        parent::__construct();
        $this->setPrompt('❯ ');
    }

    public function handleInput(string $data): void
    {
        // Ctrl+C → quit (before InputWidget swallows the byte).
        if ($data === Key::ctrl('c')) {
            $this->dispatchQuit();

            return;
        }

        parent::handleInput($data);
    }
}
