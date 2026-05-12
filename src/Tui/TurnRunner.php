<?php

declare(strict_types=1);

namespace Sfcode\Tui;

use Revolt\EventLoop;
use Sfcode\Agent\AgentLoop;
use Sfcode\Agent\MessageHistory;
use Sfcode\Session\SessionStore;
use Sfcode\Tui\Widget\ActivityWidget;
use Sfcode\Tui\Widget\HeaderWidget;
use Sfcode\Tui\Widget\OutputWidget;
use Sfcode\Tui\Widget\StatusBarWidget;
use Symfony\Component\Tui\Tui;
use Symfony\Component\Tui\Widget\LoaderWidget;
use Symfony\Component\Tui\Widget\MarkdownWidget;
use Throwable;

/**
 * Runs a single agentic turn inside the TUI.
 *
 * Owns the UI choreography around a turnStream():
 *  - spawn/destroy a LoaderWidget between LLM iterations
 *  - build a streaming MarkdownWidget per text phase
 *  - update ActivityWidget (thinking / responding / toolCall)
 *  - update the token counter in HeaderWidget
 *  - persist the session after each turn
 *  - error handling with the activity bar surfacing the error for 2s
 *
 * The actual LLM work is deferred via EventLoop::queue() so the submit
 * callback that invokes us is never blocked.
 */
final class TurnRunner
{
    public function __construct(
        private readonly Tui $tui,
        private readonly OutputWidget $output,
        private readonly ActivityWidget $activity,
        private readonly HeaderWidget $header,
        private readonly StatusBarWidget $statusBar,
        private readonly AgentLoop $agent,
        private readonly SessionStore $sessions,
    ) {
    }

    /**
     * Runs a turn. `$busy` is mutable and passed by reference: it flips to
     * `true` immediately and back to `false` once the turn finishes.
     *
     * @param callable(): string $statusLabel Computes the status bar label (auto mode / confirmations)
     */
    public function run(string $userInput, MessageHistory $history, string $sessionId, callable $statusLabel, bool &$busy): void
    {
        $this->output->appendUser($userInput);
        $this->statusBar->setExtra($statusLabel().' • working');
        $this->tui->requestRender();

        $busy = true;
        $current = null;
        $loader = null;

        $startLoader = function () use (&$loader): void {
            if (null !== $loader) {
                return;
            }
            $loader = new LoaderWidget('Thinking…');
            $this->output->add($loader);
        };

        $stopLoader = function () use (&$loader): void {
            if (null === $loader) {
                return;
            }
            $loader->stop();
            $this->output->remove($loader);
            $loader = null;
        };

        $onThinking = function () use (&$current, $startLoader): void {
            $this->activity->thinking();
            // New LLM iteration: bring back a loader and force a fresh
            // assistant widget for the next text chunk.
            $current = null;
            $startLoader();
            $this->tui->processRender();
        };

        $onChunk = function (string $delta, string $accumulated) use (&$current, $stopLoader): void {
            $stopLoader();
            if (null === $current) {
                $current = new MarkdownWidget('');
                $this->output->add($current);
                $this->activity->responding();
            }
            $current->setText($accumulated);
            $this->tui->processRender();
        };

        $onToolCall = function (string $name, string $summary) use ($stopLoader): void {
            $stopLoader();
            $this->output->appendToolCall($name, $summary);
            $this->activity->toolCall($name, $summary);
            $this->tui->processRender();
        };

        // Immediate "thinking" phase as soon as submit lands (before the deferred queue).
        $onThinking();

        EventLoop::queue(function () use (
            $userInput,
            $history,
            $sessionId,
            $statusLabel,
            $onChunk,
            $onToolCall,
            $onThinking,
            $stopLoader,
            &$busy,
        ): void {
            $hadError = false;
            try {
                $this->agent->turnStream($history, $userInput, $onChunk, $onToolCall, $onThinking);
            } catch (Throwable $ex) {
                $hadError = true;
                $this->output->appendError($ex->getMessage());
                $this->activity->error($ex->getMessage());
            }

            $stopLoader();

            $tokens = $this->agent->tokens();
            $this->header->setTokens($tokens['prompt'], $tokens['completion']);
            $this->statusBar->setExtra($statusLabel());

            try {
                $this->sessions->save($history, $sessionId);
            } catch (Throwable $ex) {
                $this->output->appendError('Session save failed: '.$ex->getMessage());
            }

            $busy = false;

            if ($hadError) {
                $this->tui->processRender();
                EventLoop::delay(2.0, function (): void {
                    $this->activity->clear();
                    $this->tui->requestRender();
                });

                return;
            }

            $this->activity->clear();
            $this->tui->requestRender();
        });
    }
}
