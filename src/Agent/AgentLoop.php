<?php

declare(strict_types=1);

namespace Sfcode\Agent;

use Sfcode\Console\Renderer;
use Sfcode\Permission\PermissionManager;
use Sfcode\Prompt\SystemPromptBuilder;
use Symfony\AI\Agent\Toolbox\Exception\ToolExecutionExceptionInterface;
use Symfony\AI\Agent\Toolbox\Toolbox;
use Symfony\AI\Agent\Toolbox\ToolResult;
use Symfony\AI\Agent\Toolbox\ToolResultConverter;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\AI\Platform\Result\ToolCall;
use Symfony\AI\Platform\Result\ToolCallResult;

/**
 * LE cœur de sfcode : la boucle agentique.
 *
 * Pattern universel à tous les agents :
 *
 *   while (true) {
 *       réponse = LLM(historique, tools)
 *       si réponse est un ToolCallResult :
 *           pour chaque appel : exécuter, réinjecter le résultat
 *           continuer la boucle
 *       sinon :
 *           c'est la réponse texte finale → sortie
 *   }
 *
 * On intercale PermissionManager avant chaque exécution de tool.
 */
final class AgentLoop
{
    private readonly ToolResultConverter $toolResultConverter;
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
        $this->toolResultConverter = new ToolResultConverter();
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
            $deferred = $this->platform->invoke(
                $this->model,
                $history->bag(),
                ['tools' => $this->toolbox->getTools()],
            );

            $this->accumulateTokens($deferred);
            $result = $deferred->getResult();

            // Cas 1 : tool calls.
            if ($result instanceof ToolCallResult) {
                /** @var ToolCall[] $toolCalls */
                $toolCalls = $result->getContent();
                $history->append(Message::ofAssistant(toolCalls: $toolCalls));

                foreach ($toolCalls as $toolCall) {
                    $this->renderer->toolCall(
                        $toolCall->getName(),
                        $this->summarizeArgs($toolCall->getArguments()),
                    );

                    if (!$this->permissions->ask($toolCall->getName(), $toolCall->getArguments())) {
                        $history->append(Message::ofToolCall(
                            $toolCall,
                            'Refusé par l\'utilisateur. Ne pas réessayer ce tool sur les mêmes arguments.',
                        ));
                        continue;
                    }

                    try {
                        $toolResult = $this->toolbox->execute($toolCall);
                        $content = $this->toolResultConverter->convert($toolResult) ?? '';
                        $history->append(Message::ofToolCall($toolCall, $content));
                    } catch (ToolExecutionExceptionInterface $e) {
                        $message = $e->getMessage();
                        $this->renderer->error("{$toolCall->getName()} : {$message}");
                        $history->append(Message::ofToolCall($toolCall, "ERREUR : {$message}"));
                    } catch (\Throwable $e) {
                        $this->renderer->error("{$toolCall->getName()} : " . $e->getMessage());
                        $history->append(Message::ofToolCall($toolCall, 'ERREUR : ' . $e->getMessage()));
                    }
                }

                continue;
            }

            // Cas 2 : réponse texte finale.
            $text = (string) $result->getContent();
            $history->append(Message::ofAssistant($text));
            return $text;
        }
    }

    /**
     * @param array<string, mixed> $args
     */
    private function summarizeArgs(array $args): string
    {
        $first = array_key_first($args);
        if ($first === null) {
            return '';
        }
        $val = is_scalar($args[$first]) ? (string) $args[$first] : (string) json_encode($args[$first]);
        return mb_strlen($val) > 60 ? mb_substr($val, 0, 60) . '…' : $val;
    }

    private function accumulateTokens(object $deferred): void
    {
        if (!method_exists($deferred, 'getMetadata')) {
            return;
        }
        $meta = $deferred->getMetadata();
        if (!is_object($meta) || !method_exists($meta, 'all')) {
            return;
        }
        $all = $meta->all();
        $usage = $all['token_usage'] ?? null;
        if (is_object($usage)) {
            if (method_exists($usage, 'getPromptTokens')) {
                $this->promptTokens += (int) $usage->getPromptTokens();
            }
            if (method_exists($usage, 'getCompletionTokens')) {
                $this->completionTokens += (int) $usage->getCompletionTokens();
            }
        }
    }
}
