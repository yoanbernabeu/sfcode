<?php

declare(strict_types=1);

namespace Sfcode\Permission;

use Sfcode\Console\Renderer;

/**
 * Gère l'autorisation d'exécution de chaque tool call.
 *
 * Trois étages :
 *  1. mode global (Default / Auto / Confirm)
 *  2. règle par tool (allow / ask / deny) qui s'applique en mode Default
 *  3. réponse utilisateur à la volée (y / N / a)
 *
 * Le tout est intercalé dans AgentLoop, juste avant Toolbox::execute().
 */
final class PermissionManager
{
    /**
     * Règles par défaut : on autorise sans demander toutes les lectures,
     * on demande pour tout ce qui écrit ou exécute du shell.
     *
     * @var array<string, 'allow'|'ask'|'deny'>
     */
    private array $rules = [
        'read'         => 'allow',
        'ls'           => 'allow',
        'glob'         => 'allow',
        'skill'        => 'allow',
        'current_time' => 'allow',
        'write'        => 'ask',
        'edit'         => 'ask',
        'bash'         => 'ask',
    ];

    public function __construct(
        private readonly Renderer $renderer,
        private PermissionMode $mode = PermissionMode::Default_,
    ) {
    }

    public function mode(): PermissionMode
    {
        return $this->mode;
    }

    public function setMode(PermissionMode $m): void
    {
        $this->mode = $m;
    }

    /** @return array<string, string> */
    public function rules(): array
    {
        return $this->rules;
    }

    public function ask(string $tool, array $args): bool
    {
        $rule = match ($this->mode) {
            PermissionMode::Auto    => 'allow',
            PermissionMode::Confirm => 'ask',
            PermissionMode::Default_ => $this->rules[$tool] ?? 'ask',
        };

        if ($rule === 'allow') {
            return true;
        }
        if ($rule === 'deny') {
            $this->renderer->warn("{$tool} refusé (politique « deny »).");
            return false;
        }

        $preview = json_encode($args, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $this->renderer->warn("Autoriser {$tool}({$preview}) ? [y/N/a]");

        $response = strtolower(trim((string) fgets(\STDIN)));
        if ($response === 'a') {
            $this->mode = PermissionMode::Auto;
            $this->renderer->info('Mode auto activé pour la session.');
            return true;
        }

        return $response === 'y';
    }
}
