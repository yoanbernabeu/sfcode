<?php

declare(strict_types=1);

namespace Sfcode\Permission;

/**
 * Authorizes execution of each tool call.
 *
 * Three layers:
 *  1. Global mode (Default / Auto / Confirm)
 *  2. Per-tool rule (allow / ask / deny) applied in Default mode
 *  3. Delegation to a PermissionRequester for the 'ask' case (TUI overlay)
 *
 * Called from AgentLoop right before Toolbox::execute().
 */
final class PermissionManager
{
    private ?PermissionRequester $requester = null;

    /**
     * Default rules: allow read-only tools without asking, prompt for anything
     * that writes or runs shell commands.
     *
     * @var array<string, 'allow'|'ask'|'deny'>
     */
    private array $rules = [
        'read' => 'allow',
        'ls' => 'allow',
        'glob' => 'allow',
        'skill' => 'allow',
        'current_time' => 'allow',
        'write' => 'ask',
        'edit' => 'ask',
        'bash' => 'ask',
    ];

    public function __construct(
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

    /**
     * Injects a requester (typically TuiPermissionRequester).
     * Without a requester, `ask` tools are denied by default for safety.
     */
    public function setRequester(?PermissionRequester $r): void
    {
        $this->requester = $r;
    }

    /** @return array<string, string> */
    public function rules(): array
    {
        return $this->rules;
    }

    /**
     * @param array<string, mixed> $args
     */
    public function ask(string $tool, array $args): bool
    {
        $rule = match ($this->mode) {
            PermissionMode::Auto => 'allow',
            PermissionMode::Confirm => 'ask',
            PermissionMode::Default_ => $this->rules[$tool] ?? 'ask',
        };

        if ('allow' === $rule) {
            return true;
        }
        if ('deny' === $rule) {
            return false;
        }

        // Rule = 'ask' → delegate to the requester (UI). Without one, deny for safety.
        if (null === $this->requester) {
            return false;
        }

        $answer = $this->requester->request($tool, $args);
        if ('allow_always' === $answer) {
            $this->mode = PermissionMode::Auto;

            return true;
        }

        return 'allow' === $answer;
    }
}
