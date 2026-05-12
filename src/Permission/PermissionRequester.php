<?php

declare(strict_types=1);

namespace Sfcode\Permission;

/**
 * Abstract contract for asking a user confirmation.
 *
 * Concrete implementation: {@see \Sfcode\Tui\TuiPermissionRequester} which
 * opens a modal overlay and suspends the current Revolt fiber until the user
 * answers.
 */
interface PermissionRequester
{
    /**
     * Returns:
     *  - 'allow'        → allow once
     *  - 'deny'         → reject
     *  - 'allow_always' → switch the session globally to Auto mode
     *
     * @param array<string, mixed> $args
     *
     * @return 'allow'|'deny'|'allow_always'
     */
    public function request(string $tool, array $args): string;
}
