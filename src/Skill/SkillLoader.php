<?php

declare(strict_types=1);

namespace Sfcode\Skill;

use Symfony\Component\Finder\Finder;
use Symfony\Component\Yaml\Yaml;

/**
 * Charge les skills depuis plusieurs dossiers en cascade.
 *
 * Convention : un SKILL.md par dossier de skill, dans un dossier qui
 * porte le nom de la skill. Frontmatter YAML obligatoire avec `name`
 * et `description`. Format 100 % compatible avec celui de Claude Code,
 * pour que les viewers puissent réutiliser leur bibliothèque existante.
 *
 * Cascade : un nom de skill rencontré une première fois « gagne »
 * (project > user, l'ordre des chemins fait foi).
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

            $finder = (new Finder())
                ->in($dir)
                ->files()
                ->name('SKILL.md')
                ->depth('< 3');

            foreach ($finder as $file) {
                $skill = $this->parse($file->getPath(), $file->getContents());
                if ($skill === null) {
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

        return new Skill(
            name: (string) $meta['name'],
            description: (string) $meta['description'],
            path: $dir,
            allowedTools: isset($meta['allowed-tools']) ? (array) $meta['allowed-tools'] : null,
        );
    }
}
