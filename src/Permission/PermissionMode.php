<?php

declare(strict_types=1);

namespace Sfcode\Permission;

/**
 * Les trois modes globaux du système de permissions de sfcode.
 *
 * - Default : les règles par tool définies dans PermissionManager s'appliquent.
 * - Auto    : tout est autorisé sans demander (mode confiance, /auto).
 * - Confirm : tout demande, même les lectures (mode paranoia).
 */
enum PermissionMode: string
{
    case Default_ = 'default';
    case Auto = 'auto';
    case Confirm = 'confirm';
}
