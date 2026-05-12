<?php

declare(strict_types=1);

namespace Sfcode\Skill;

/**
 * A skill = a directory containing a SKILL.md file with YAML frontmatter.
 *
 * The structure is intentionally minimal: name, description, path on disk.
 * The full body (instructions) is loaded on demand via `readBody()`. This is
 * the "progressive disclosure" pattern: only name + description are injected
 * into the system prompt; the body is fetched only when the LLM invokes the
 * `skill` tool.
 */
final class Skill
{
    /**
     * @param list<string>|null $allowedTools
     */
    public function __construct(
        public readonly string $name,
        public readonly string $description,
        public readonly string $path,
        public readonly ?array $allowedTools = null,
    ) {
    }

    public function readBody(): string
    {
        $content = file_get_contents($this->path.'/SKILL.md');
        if (false === $content) {
            return "ERROR: unable to read {$this->path}/SKILL.md";
        }

        // Strip the YAML frontmatter before returning the body.
        return preg_replace('/^---\n.+?\n---\n+/s', '', $content) ?? $content;
    }
}
