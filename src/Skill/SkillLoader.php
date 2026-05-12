<?php

declare(strict_types=1);

namespace Sfcode\Skill;

use Symfony\Component\Finder\Finder;
use Symfony\Component\Yaml\Yaml;

/**
 * Loads skills from a cascade of directories.
 *
 * Convention: one SKILL.md per skill directory, with YAML frontmatter exposing
 * `name` and `description`. The format is fully compatible with Claude Code so
 * existing skill libraries can be reused as-is.
 *
 * Cascade: the first occurrence of a skill name wins (project > user, in the
 * order paths are provided).
 */
final class SkillLoader
{
    /** @var Skill[] */
    private array $skills = [];
    private bool $loaded = false;

    /** @param string[] $paths */
    public function __construct(private readonly array $paths)
    {
    }

    /** @return Skill[] */
    public function all(): array
    {
        if (!$this->loaded) {
            $this->load();
        }

        return $this->skills;
    }

    public function find(string $name): ?Skill
    {
        foreach ($this->all() as $s) {
            if ($s->name === $name) {
                return $s;
            }
        }

        return null;
    }

    private function load(): void
    {
        foreach ($this->paths as $dir) {
            if (!is_dir($dir)) {
                continue;
            }

            $finder = new Finder()
                ->in($dir)
                ->files()
                ->name('SKILL.md')
                ->depth('< 3');

            foreach ($finder as $file) {
                $skill = $this->parse($file->getPath(), $file->getContents());
                if (null === $skill) {
                    continue;
                }
                $alreadyLoaded = false;
                foreach ($this->skills as $existing) {
                    if ($existing->name === $skill->name) {
                        $alreadyLoaded = true;
                        break;
                    }
                }
                if (!$alreadyLoaded) {
                    $this->skills[] = $skill;
                }
            }
        }

        $this->loaded = true;
    }

    private function parse(string $dir, string $content): ?Skill
    {
        if (!preg_match('/^---\n(.+?)\n---/s', $content, $m)) {
            return null;
        }

        $meta = Yaml::parse($m[1]) ?? [];
        if (!isset($meta['name'], $meta['description'])) {
            return null;
        }

        $allowedTools = null;
        if (isset($meta['allowed-tools']) && \is_array($meta['allowed-tools'])) {
            $allowedTools = array_values(array_map(static fn ($t) => (string) $t, $meta['allowed-tools']));
        }

        return new Skill(
            name: (string) $meta['name'],
            description: (string) $meta['description'],
            path: $dir,
            allowedTools: $allowedTools,
        );
    }
}
