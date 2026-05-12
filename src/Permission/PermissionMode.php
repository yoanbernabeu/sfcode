<?php

declare(strict_types=1);

namespace Sfcode\Permission;

/**
 * The three global modes of the sfcode permission system.
 *
 * - Default: per-tool rules from PermissionManager apply.
 * - Auto:    everything is allowed without asking (trust mode, /auto).
 * - Confirm: everything is asked, even read-only tools (paranoid mode).
 */
enum PermissionMode: string
{
    case Default_ = 'default';
    case Auto = 'auto';
    case Confirm = 'confirm';
}
