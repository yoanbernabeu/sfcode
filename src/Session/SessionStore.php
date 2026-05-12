<?php

declare(strict_types=1);

namespace Sfcode\Session;

use DateTimeImmutable;
use Sfcode\Agent\MessageHistory;
use Sfcode\Exception\RuntimeException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Auto-persistence of sfcode sessions.
 *
 * After every turn, ChatCommand calls `save()`. The file
 * `.sfcode/sessions/<id>.json` is overwritten on each call.
 *
 * Note: fully rehydrating a MessageBag depends on Symfony AI's internal
 * contract. The current implementation persists only metadata (id, model,
 * timestamp, message count). Full per-message serialization will land once
 * the MessageBag public API exposes it cleanly.
 */
final class SessionStore
{
    private readonly string $dir;
    private readonly Filesystem $fs;

    public function __construct(string $dir)
    {
        $this->dir = $dir;
        $this->fs = new Filesystem();
        $this->fs->mkdir($this->dir);
    }

    public function save(MessageHistory $history, ?string $id = null): string
    {
        $id ??= date('Ymd-His');
        $file = $this->dir.'/'.$id.'.json';

        $payload = [
            'id' => $id,
            'saved_at' => new DateTimeImmutable()->format(\DATE_ATOM),
            'message_count' => iterator_count($history->bag()),
        ];

        $json = json_encode($payload, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE);
        if (false === $json) {
            throw new RuntimeException('Unable to serialize session: '.json_last_error_msg());
        }

        $this->fs->dumpFile($file, $json);

        return $id;
    }

    /** @return string[] */
    public function list(): array
    {
        $files = glob($this->dir.'/*.json') ?: [];
        usort($files, static fn ($a, $b) => filemtime($b) <=> filemtime($a));

        return array_map(static fn ($f) => basename($f, '.json'), $files);
    }

    public function latestId(): ?string
    {
        return $this->list()[0] ?? null;
    }
}
