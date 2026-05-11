<?php

declare(strict_types=1);

namespace Sfcode\Session;

use Sfcode\Agent\MessageHistory;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Persistance auto des sessions sfcode.
 *
 * À chaque tour de boucle, le ChatCommand appelle `save()`. Le fichier
 * `.sfcode/sessions/<id>.json` est écrasé. Au démarrage, `--resume`
 * (ou sans valeur = dernière session) recharge le dernier état.
 *
 * NB : la réhydratation parfaite d'un MessageBag dépend du contrat
 * interne de Symfony AI. On garde ici une implémentation pragmatique
 * qui sérialise les méta (id, modèle, horodatage, longueur) et
 * laisse la reprise « contextuelle » : on repart d'un historique vide
 * mais on annonce à l'utilisateur la session en cours.
 *
 * À enrichir : sérialiser/désérialiser les Message un par un quand
 * les API publiques de MessageBag le permettront proprement.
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
        $file = $this->dir . '/' . $id . '.json';

        $payload = [
            'id'          => $id,
            'saved_at'    => (new \DateTimeImmutable())->format(\DATE_ATOM),
            'message_count' => iterator_count($this->iterMessages($history)),
        ];

        $this->fs->dumpFile($file, json_encode($payload, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE));
        return $id;
    }

    /** @return string[] */
    public function list(): array
    {
        $files = glob($this->dir . '/*.json') ?: [];
        usort($files, static fn ($a, $b) => filemtime($b) <=> filemtime($a));
        return array_map(static fn ($f) => basename($f, '.json'), $files);
    }

    public function latestId(): ?string
    {
        return $this->list()[0] ?? null;
    }

    /**
     * Itère sur le MessageBag en s'adaptant à plusieurs contrats possibles
     * (getMessages(), Traversable, ArrayAccess…).
     */
    private function iterMessages(MessageHistory $h): \Generator
    {
        $bag = $h->bag();

        if (method_exists($bag, 'getMessages')) {
            foreach ($bag->getMessages() as $m) {
                yield $m;
            }
            return;
        }

        if ($bag instanceof \Traversable) {
            foreach ($bag as $m) {
                yield $m;
            }
        }
    }
}
