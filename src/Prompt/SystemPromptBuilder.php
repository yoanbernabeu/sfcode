<?php

declare(strict_types=1);

namespace Sfcode\Prompt;

use DateTimeImmutable;
use Sfcode\Exception\RuntimeException;
use Sfcode\Skill\SkillLoader;
use Symfony\AI\Agent\Toolbox\Toolbox;

/**
 * Composes the system prompt at runtime:
 *  - loads the `prompts/system.txt` template
 *  - injects CWD, date, OS, the tool list and the skill list
 *  - appends the content of the project's AGENTS.md (or CLAUDE.md as fallback)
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
        if (false === $tpl) {
            throw new RuntimeException("Unable to read template: {$this->templatePath}");
        }

        $cwd = getcwd() ?: '.';

        $toolLines = [];
        foreach ($toolbox->getTools() as $tool) {
            $toolLines[] = "- {$tool->getName()}: {$tool->getDescription()}";
        }

        $skillLines = [];
        foreach (($this->skills?->all() ?? []) as $s) {
            $skillLines[] = "- {$s->name}: {$s->description}";
        }

        return strtr($tpl, [
            '{{cwd}}' => $cwd,
            '{{date}}' => new DateTimeImmutable()->format('Y-m-d'),
            '{{os}}' => \PHP_OS_FAMILY,
            '{{tools}}' => [] === $toolLines ? '(none)' : implode("\n", $toolLines),
            '{{skills}}' => [] === $skillLines ? '(none)' : implode("\n", $skillLines),
            '{{agents_md}}' => $this->loadProjectFile($cwd),
        ]);
    }

    private function loadProjectFile(string $cwd): string
    {
        foreach (['AGENTS.md', 'CLAUDE.md'] as $name) {
            $f = $cwd.'/'.$name;
            if (is_file($f)) {
                return "# Project instructions ({$name})\n\n".file_get_contents($f);
            }
        }

        return '';
    }
}
