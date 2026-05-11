<?php

declare(strict_types=1);

namespace Sfcode\Skill;

/**
 * Une skill = un dossier contenant un SKILL.md avec frontmatter YAML.
 *
 * On garde la structure ultra-simple : nom, description, chemin sur disque.
 * Le contenu complet (instructions) est chargé à la demande via `readBody()`,
 * c'est exactement le principe de « progressive disclosure » : seuls
 * name + description sont injectés dans le system prompt.
 */
final class Skill
{
    public function __construct(
        public readonly string $name,
        public readonly string $description,
        public readonly string $path,
        public readonly ?array $allowedTools = null,
    ) {
    }

    public function readBody(): string
    {
        $content = file_get_contents($this->path . '/SKILL.md');
        if ($content === false) {
            return "ERREUR : impossible de lire {$this->path}/SKILL.md";
        }

        // Retire le frontmatter avant de retourner le corps.
        return preg_replace('/^---\n.+?\n---\n+/s', '', $content) ?? $content;
    }
}
