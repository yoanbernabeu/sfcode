<?php

declare(strict_types=1);

namespace Sfcode\Tool;

use Symfony\AI\Agent\Toolbox\Attribute\AsTool;
use Symfony\Component\Filesystem\Filesystem;

#[AsTool('write', 'Creates or overwrites a file with the given content. Creates parent directories as needed.')]
final class WriteTool
{
    public function __invoke(string $path, string $content): string
    {
        new Filesystem()->dumpFile($path, $content);

        return \sprintf('OK: wrote %d bytes to %s', \strlen($content), $path);
    }
}
