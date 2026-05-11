<?php

declare(strict_types=1);

namespace Sfcode\Agent;

use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Message\MessageInterface;

/**
 * Wrapper minimal autour d'un MessageBag Symfony AI.
 *
 * On garde un objet à nous pour pouvoir le sérialiser, le compacter,
 * le reset sans dépendre du contrat interne du MessageBag.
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
