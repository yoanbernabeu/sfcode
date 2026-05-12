<?php

declare(strict_types=1);

namespace Sfcode\Exception;

/**
 * Thrown when SFCODE_PROVIDER points to an unsupported provider, or to a
 * provider whose Symfony AI bridge is not installed.
 */
final class UnknownProviderException extends RuntimeException
{
    public static function bridgeMissing(string $provider, string $package): self
    {
        return new self(\sprintf(
            'Bridge "%s" not found. Install the Composer package "%s".',
            $provider,
            $package,
        ));
    }
}
