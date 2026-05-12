<?php

declare(strict_types=1);

namespace Sfcode\Agent;

use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Message\MessageInterface;

/**
 * Minimal wrapper around a Symfony AI MessageBag.
 *
 * Owning our own type lets us serialize, compact and reset the history
 * without depending on the internal contract of MessageBag.
 */
final class MessageHistory
{
    private MessageBag $bag;

    public function __construct(string $systemPrompt)
    {
        $this->bag = new MessageBag(Message::forSystem($systemPrompt));
    }

    public function append(MessageInterface $m): void
    {
        $this->bag->add($m);
    }

    public function bag(): MessageBag
    {
        return $this->bag;
    }

    public function reset(string $systemPrompt): void
    {
        $this->bag = new MessageBag(Message::forSystem($systemPrompt));
    }
}
