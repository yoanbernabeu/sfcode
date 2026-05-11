<?php

declare(strict_types=1);

namespace Sfcode\Prompt;

use Sfcode\Skill\SkillLoader;
use Symfony\AI\Agent\Toolbox\Toolbox;

/**
 * Compose le system prompt à chaud :
 *  - charge le template `prompts/system.txt` ;
 *  - injecte CWD, date, OS, liste des tools, liste des skills ;
 *  - inclut le contenu de AGENTS.md (ou CLAUDE.md en fallback) du projet courant.
 */
final class SystemPromptBuilder
{
    public function __construct(
        private readonly string $templatePath,
        private readonly ?SkillLoader $skills = null,
    ) {
    }

    public function build(Toolbox $toolbox): string
    {
        $tpl = file_get_contents($this->templatePath);
        if ($tpl === false) {
            throw new \RuntimeException("Impossible de lire le template : {$this->templatePath}");
        }

        $cwd = getcwd() ?: '.';

        $toolLines = [];
        foreach ($toolbox->getMap() as $tool) {
            $name = is_array($tool) ? ($tool['name'] ?? '?') : (string) $tool;
            $desc = is_array($tool) ? ($tool['description'] ?? '') : '';
            $toolLines[] = "- {$name} : {$desc}";
        }

        $skillLines = [];
        foreach (($this->skills?->all() ?? []) as $s) {
            $skillLines[] = "- {$s->name} : {$s->description}";
        }

        return strtr($tpl, [
            '{{cwd}}'       => $cwd,
            '{{date}}'      => (new \DateTimeImmutable())->format('Y-m-d'),
            '{{os}}'        => \PHP_OS_FAMILY,
            '{{tools}}'     => $toolLines === [] ? '(aucun)' : implode("\n", $toolLines),
            '{{skills}}'    => $skillLines === [] ? '(aucune)' : implode("\n", $skillLines),
            '{{agents_md}}' => $this->loadProjectFile($cwd),
        ]);
    }

    private function loadProjectFile(string $cwd): string
    {
        foreach (['AGENTS.md', 'CLAUDE.md'] as $name) {
            $f = $cwd . '/' . $name;
            if (is_file($f)) {
                return "# Instructions projet ({$name})\n\n" . file_get_contents($f);
            }
        }
        return '';
    }
}
