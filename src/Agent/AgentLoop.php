<?php

declare(strict_types=1);

namespace Sfcode\Agent;

use Sfcode\Console\Renderer;
use Sfcode\Permission\PermissionManager;
use Sfcode\Prompt\SystemPromptBuilder;
use Symfony\AI\Agent\Toolbox\Toolbox;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\PlatformInterface;

/**
 * LE cœur de sfcode : la boucle agentique.
 *
 * Au chapitre 7, on délègue la construction du system prompt à SystemPromptBuilder,
 * qui injecte CWD/date/tools/AGENTS.md dynamiquement.
 */
final class AgentLoop
{
    private int $promptTokens = 0;
    private int $completionTokens = 0;

    public function __construct(
        private readonly PlatformInterface $platform,
        private readonly Toolbox $toolbox,
        private readonly PermissionManager $permissions,
        private readonly SystemPromptBuilder $systemPromptBuilder,
        private readonly Renderer $renderer,
        private string $model = 'gpt-5-mini',
    ) {
    }

    public function systemPrompt(): string
    {
        return $this->systemPromptBuilder->build($this->toolbox);
    }

    public function setModel(string $model): void
    {
        $this->model = $model;
    }

    public function model(): string
    {
        return $this->model;
    }

    /**
     * @return array{prompt:int, completion:int}
     */
    public function tokens(): array
    {
        return ['prompt' => $this->promptTokens, 'completion' => $this->completionTokens];
    }

    public function turn(MessageHistory $history, string $userInput): string
    {
        $history->append(Message::ofUser($userInput));

        while (true) {
            $result = $this->platform
                ->invoke($this->model, $history->bag(), [
                    'tools' => $this->toolbox->getMap(),
                ])
                ->getResult();

            $this->accumulateTokens($result);

            $toolCalls = method_exists($result, 'getToolCalls') ? ($result->getToolCalls() ?? []) : [];

            if (\count($toolCalls) > 0) {
                $history->append(Message::ofAssistant(toolCalls: $toolCalls));

                foreach ($toolCalls as $call) {
                    $name = $call->getName();
                    $args = (array) $call->getArguments();

                    $this->renderer->toolCall($name, $this->summarizeArgs($args));

                    if (!$this->permissions->ask($name, $args)) {
                        $history->append(Message::forToolResult(
                            $call->getId(),
                            'Refusé par l\'utilisateur. Ne pas réessayer ce tool sur les mêmes arguments.'
                        ));
                        continue;
                    }

                    try {
                        $output = $this->toolbox->execute($name, $args);
                        $history->append(Message::forToolResult($call->getId(), (string) $output));
                    } catch (\Throwable $e) {
                        $this->renderer->error("{$name} : " . $e->getMessage());
                        $history->append(Message::forToolResult($call->getId(), 'ERREUR : ' . $e->getMessage()));
                    }
                }

                continue;
            }

            $text = (string) $result->getContent();
            $history->append(Message::ofAssistant($text));
            return $text;
        }
    }

    private function summarizeArgs(array $args): string
    {
        $first = array_key_first($args);
        if ($first === null) {
            return '';
        }
        $val = is_scalar($args[$first]) ? (string) $args[$first] : json_encode($args[$first]);
        return mb_strlen($val) > 60 ? mb_substr($val, 0, 60) . '…' : $val;
    }

    private function accumulateTokens(mixed $result): void
    {
        if (!method_exists($result, 'getMetadata')) {
            return;
        }
        $meta = $result->getMetadata();
        $usage = is_array($meta) ? ($meta['usage'] ?? null) : null;
        if (is_array($usage)) {
            $this->promptTokens     += (int) ($usage['prompt_tokens'] ?? 0);
            $this->completionTokens += (int) ($usage['completion_tokens'] ?? 0);
        }
    }
}
