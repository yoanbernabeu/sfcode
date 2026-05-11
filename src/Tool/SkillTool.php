<?php

declare(strict_types=1);

namespace Sfcode\Tool;

use Sfcode\Skill\SkillLoader;
use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

/**
 * Tool d'invocation d'une skill.
 *
 * Le principe de la progressive disclosure :
 *  - name + description de chaque skill sont injectés dans le system prompt
 *    au boot, donc l'agent « voit » ce qui existe sans payer le coût tokens
 *    du corps complet ;
 *  - quand l'agent décide d'utiliser une skill, il appelle skill(name) et
 *    récupère alors les instructions complètes.
 */
#[AsTool(
    'skill',
    'Charge le contenu complet d\'une skill (instructions, contexte, exemples) par son nom. À utiliser avant d\'agir quand une skill semble pertinente pour la tâche en cours.'
)]
final class SkillTool
{
    public function __construct(private readonly SkillLoader $loader)
    {
    }

    public function __invoke(string $name): string
    {
        $skill = $this->loader->find($name);
        if ($skill === null) {
            $available = array_map(static fn ($s) => $s->name, $this->loader->all());
            $hint = $available === [] ? '(aucune skill disponible)' : 'Disponibles : ' . implode(', ', $available);
            return "ERREUR : skill « {$name} » introuvable. {$hint}";
        }

        return $skill->readBody();
    }
}
