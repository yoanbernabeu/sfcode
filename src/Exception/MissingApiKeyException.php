<?php

declare(strict_types=1);

namespace Sfcode\Exception;

/**
 * Thrown when a cloud platform is requested but no API key is configured
 * (the related environment variable is missing from .env.local).
 */
final class MissingApiKeyException extends RuntimeException
{
    public static function forProvider(string $provider, string $envVar): self
    {
        return new self(\sprintf(
            'Missing API key for provider "%s": %s must be set in .env.local.',
            $provider,
            $envVar,
        ));
    }
}
