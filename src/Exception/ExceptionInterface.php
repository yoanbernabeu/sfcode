<?php

declare(strict_types=1);

namespace Sfcode\Exception;

use Throwable;

/**
 * Marker interface for every exception thrown by the Sfcode namespace.
 *
 * Use `catch (\Sfcode\Exception\ExceptionInterface $e)` to catch only the
 * exceptions emitted by our own code (and ignore third-party ones).
 */
interface ExceptionInterface extends Throwable
{
}
