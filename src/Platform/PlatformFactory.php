<?php

declare(strict_types=1);

namespace Sfcode\Platform;

use Sfcode\Exception\MissingApiKeyException;
use Sfcode\Exception\UnknownProviderException;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\Component\HttpClient\AmpHttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Builds the Symfony AI PlatformInterface based on SFCODE_PROVIDER:
 *   - "openai" (default): requires OPENAI_API_KEY
 *   - "ollama":           uses OLLAMA_URL (defaults to http://localhost:11434)
 */
final class PlatformFactory
{
    public function create(): PlatformInterface
    {
        $provider = strtolower($_ENV['SFCODE_PROVIDER'] ?? 'openai');
        $httpClient = self::httpClient();

        if ('ollama' === $provider) {
            $factory = 'Symfony\\AI\\Platform\\Bridge\\Ollama\\PlatformFactory';
            if (!class_exists($factory)) {
                throw UnknownProviderException::bridgeMissing('ollama', 'symfony/ai-ollama-platform');
            }
            $url = $_ENV['OLLAMA_URL'] ?? 'http://localhost:11434';

            /* @var PlatformInterface */
            return $factory::create($url, $httpClient);
        }

        $factory = 'Symfony\\AI\\Platform\\Bridge\\OpenAi\\PlatformFactory';
        if (!class_exists($factory)) {
            throw UnknownProviderException::bridgeMissing('openai', 'symfony/ai-open-ai-platform');
        }
        $key = $_ENV['OPENAI_API_KEY']
            ?? throw MissingApiKeyException::forProvider('openai', 'OPENAI_API_KEY');

        /* @var PlatformInterface */
        return $factory::create($key, $httpClient);
    }

    /**
     * Async HTTP client based on amphp.
     *
     * Symfony's default CurlHttpClient blocks PHP inside the curl C extension
     * for the whole duration of the request → frozen Revolt event loop, lagging
     * Ctrl+C, stalled spinner. AmpHttpClient uses amphp/http-client which
     * yields back to the Revolt event loop between each SSE chunk → the UI
     * stays responsive throughout the stream.
     */
    private static function httpClient(): HttpClientInterface
    {
        return new AmpHttpClient();
    }

    public static function defaultModel(): string
    {
        return ('ollama' === strtolower($_ENV['SFCODE_PROVIDER'] ?? 'openai'))
            ? 'qwen2.5-coder:7b'
            : 'gpt-5-mini';
    }

    public static function modelFromEnv(): string
    {
        $env = $_ENV['SFCODE_MODEL'] ?? '';

        return '' !== $env ? (string) $env : self::defaultModel();
    }
}
