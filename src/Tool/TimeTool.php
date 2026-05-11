<?php

declare(strict_types=1);

namespace Sfcode\Tool;

use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

/**
 * Tool factice pour valider la boucle agentique au chapitre 3.
 * Il sera supprimé au chapitre 4 quand on aura les vrais tools.
 */
#[AsTool('current_time', 'Retourne la date et heure courante au format ISO 8601')]
final class TimeTool
{
    public function __invoke(): string
    {
        return (new \DateTimeImmutable())->format(\DATE_ATOM);
    }
}
