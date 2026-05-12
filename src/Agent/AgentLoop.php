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
    /**
     * Plafond d'itérations de la boucle agentique pour un turn donné.
     * Garde-fou contre la divergence (LLM qui boucle sans converger).
     */
    private const MAX_ITERATIONS = 30;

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

        // Cache de déduplication intra-turn : (tool_name + args sérialisés) → résultat.
        // Si le LLM rappelle le même tool avec les mêmes args dans le même turn,
        // on lui resert le résultat avec un hint plutôt que de re-exécuter.
        $toolCache = [];
        $iteration = 0;

        while (true) {
            if (++$iteration > self::MAX_ITERATIONS) {
                $msg = sprintf(
                    'Boucle interrompue : %d itérations atteintes sans réponse finale. L\'agent diverge.',
                    self::MAX_ITERATIONS,
                );
                $this->renderer->error($msg);
                $history->append(Message::ofAssistant($msg));
                return $msg;
            }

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

                    $cacheKey = $toolCall->getName() . ':' . json_encode(
                        $toolCall->getArguments(),
                        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
                    );
                    if (isset($toolCache[$cacheKey])) {
                        $history->append(Message::ofToolCall(
                            $toolCall,
                            "[déjà appelé dans ce turn, résultat identique]\n" . $toolCache[$cacheKey],
                        ));
                        continue;
                    }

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
                        $toolCache[$cacheKey] = $content;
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
            $text = $this->stringifyContent($result->getContent());
            $history->append(Message::ofAssistant($text));
            return $text;
        }
    }

    /**
     * Stringify le content d'un Result. Selon le provider et le type de
     * réponse, on peut recevoir une string, un array de parts, ou un objet
     * stringifiable. Le cast brut (string) sur un array donne "Array"
     * avec un warning : on aplatit proprement.
     */
    private function stringifyContent(mixed $content): string
    {
        if (is_string($content)) {
            return $content;
        }
        if (is_array($content)) {
            $parts = [];
            foreach ($content as $part) {
                $parts[] = $this->stringifyContent($part);
            }
            return implode("\n", array_filter($parts, static fn (string $p): bool => $p !== ''));
        }
        if (is_object($content) && method_exists($content, '__toString')) {
            return (string) $content;
        }
        if (is_scalar($content) || $content === null) {
            return (string) $content;
        }
        return (string) json_encode($content, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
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
