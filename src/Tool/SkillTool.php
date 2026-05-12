<?php

declare(strict_types=1);

namespace Sfcode\Tool;

use Sfcode\Skill\SkillLoader;
use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

/**
 * Tool used to invoke a skill.
 *
 * Progressive disclosure pattern:
 *  - each skill's name + description is injected into the system prompt at
 *    boot, so the agent "sees" what's available without paying the token cost
 *    of the full body;
 *  - when the agent decides to use a skill, it calls skill(name) to fetch the
 *    complete instructions.
 */
#[AsTool(
    'skill',
    'Loads the full content of a skill (instructions, context, examples) by name. Call this before acting whenever a skill seems relevant to the current task.'
)]
final class SkillTool
{
    public function __construct(private readonly SkillLoader $loader)
    {
    }

    public function __invoke(string $name): string
    {
        $skill = $this->loader->find($name);
        if (null === $skill) {
            $available = array_map(static fn ($s) => $s->name, $this->loader->all());
            $hint = [] === $available ? '(no skill available)' : 'Available: '.implode(', ', $available);

            return "ERROR: skill \"{$name}\" not found. {$hint}";
        }

        return $skill->readBody();
    }
}
