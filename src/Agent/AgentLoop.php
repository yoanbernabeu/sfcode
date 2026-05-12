<?php

declare(strict_types=1);

namespace Sfcode\Agent;

use Sfcode\Exception\InvalidArgumentException;
use Sfcode\Permission\PermissionManager;
use Sfcode\Prompt\SystemPromptBuilder;
use Symfony\AI\Agent\Toolbox\Toolbox;
use Symfony\AI\Agent\Toolbox\ToolResultConverter;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\AI\Platform\Result\StreamResult;
use Symfony\AI\Platform\Result\ToolCall;
use Symfony\AI\Platform\Result\ToolCallResult;
use Throwable;

/**
 * The heart of sfcode: the agentic loop.
 *
 * Universal pattern for all agents:
 *
 *   while (true) {
 *       response = LLM(history, tools)
 *       if response contains tool calls:
 *           for each call: permission → execute → re-inject the result
 *           continue
 *       else:
 *           it's the final text response → return
 *   }
 *
 * Two public variants:
 *  - turn()       blocking, the text response arrives in a single block at the end
 *  - turnStream() streaming, text chunks are yielded via $onChunk
 *
 * The tool-calling logic (dedup cache, permission, execution, error handling)
 * is shared between both variants via executeToolCalls().
 */
final class AgentLoop
{
    /**
     * Maximum number of iterations of the agentic loop within a single turn.
     *
     * Safety net against actual divergence (LLM calling the same tools in a
     * loop without converging). Intra-turn dedup already prevents pure
     * divergence; this counter catches subtler loops.
     *
     * 100 is large enough to handle realistic multi-file exploration (reading
     * 30+ files plus edits) while remaining a visible ceiling. Override via
     * SFCODE_MAX_ITERATIONS.
     */
    private const int DEFAULT_MAX_ITERATIONS = 100;

    private readonly int $maxIterations;
    private readonly ToolResultConverter $toolResultConverter;
    private int $promptTokens = 0;
    private int $completionTokens = 0;

    /** @var non-empty-string */
    private string $model;

    /**
     * @param non-empty-string $model
     */
    public function __construct(
        private readonly PlatformInterface $platform,
        private readonly Toolbox $toolbox,
        private readonly PermissionManager $permissions,
        private readonly SystemPromptBuilder $systemPromptBuilder,
        string $model = 'gpt-5-mini',
    ) {
        if ('' === $model) {
            throw new InvalidArgumentException('Model name cannot be empty.');
        }

        $this->model = $model;
        $this->toolResultConverter = new ToolResultConverter();
        $envMax = (int) ($_ENV['SFCODE_MAX_ITERATIONS'] ?? 0);
        $this->maxIterations = $envMax > 0 ? $envMax : self::DEFAULT_MAX_ITERATIONS;
    }

    public function systemPrompt(): string
    {
        return $this->systemPromptBuilder->build($this->toolbox);
    }

    /**
     * @param non-empty-string $model
     */
    public function setModel(string $model): void
    {
        if ('' === $model) {
            throw new InvalidArgumentException('Model name cannot be empty.');
        }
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

    /**
     * Blocking turn. Optional UI callbacks:
     *  - $onToolCall($name, $summary)  before each tool execution
     *  - $onThinking()                 before each LLM call (network wait)
     *
     * @param ?callable(string, string): void $onToolCall
     * @param ?callable(): void $onThinking
     */
    public function turn(
        MessageHistory $history,
        string $userInput,
        ?callable $onToolCall = null,
        ?callable $onThinking = null,
    ): string {
        $history->append(Message::ofUser($userInput));

        $toolCache = [];
        $iteration = 0;

        while (true) {
            if (++$iteration > $this->maxIterations) {
                return $this->failOnMaxIterations($history);
            }

            if (null !== $onThinking) {
                $onThinking();
            }

            $deferred = $this->platform->invoke(
                $this->model,
                $history->bag(),
                ['tools' => $this->toolbox->getTools()],
            );

            $result = $deferred->getResult();
            $this->accumulateTokens($deferred);

            if ($result instanceof ToolCallResult) {
                /** @var ToolCall[] $toolCalls */
                $toolCalls = $result->getContent();
                $history->append(Message::ofAssistant(toolCalls: $toolCalls));
                $this->executeToolCalls($toolCalls, $history, $toolCache, $onToolCall);

                continue;
            }

            $text = $this->stringifyContent($result->getContent());
            $history->append(Message::ofAssistant($text));

            return $text;
        }
    }

    /**
     * Streaming variant. Three optional UI callbacks:
     *  - $onChunk($delta, $accumulated)  for each yielded text chunk
     *  - $onToolCall($name, $summary)    before each tool execution
     *  - $onThinking()                   before each LLM call
     *
     * @param callable(string, string): void $onChunk
     * @param ?callable(string, string): void $onToolCall
     * @param ?callable(): void $onThinking
     */
    public function turnStream(
        MessageHistory $history,
        string $userInput,
        callable $onChunk,
        ?callable $onToolCall = null,
        ?callable $onThinking = null,
    ): string {
        $history->append(Message::ofUser($userInput));

        $toolCache = [];
        $iteration = 0;

        while (true) {
            if (++$iteration > $this->maxIterations) {
                return $this->failOnMaxIterations($history);
            }

            if (null !== $onThinking) {
                $onThinking();
            }

            $deferred = $this->platform->invoke(
                $this->model,
                $history->bag(),
                ['tools' => $this->toolbox->getTools(), 'stream' => true],
            );

            /** @var StreamResult $result */
            $result = $deferred->getResult();

            $accumulated = '';
            $toolCallResult = null;

            foreach ($result->getContent() as $chunk) {
                if (\is_string($chunk)) {
                    $accumulated .= $chunk;
                    $onChunk($chunk, $accumulated);
                    continue;
                }
                if ($chunk instanceof ToolCallResult) {
                    $toolCallResult = $chunk;
                }
            }

            $this->accumulateTokens($deferred);

            if (null === $toolCallResult) {
                // Final text response, exit.
                $history->append(Message::ofAssistant($accumulated));

                return $accumulated;
            }

            /** @var ToolCall[] $toolCalls */
            $toolCalls = $toolCallResult->getContent();

            // Preserve any streamed text from this same iteration (rare but possible).
            $history->append(Message::ofAssistant(
                '' !== $accumulated ? $accumulated : null,
                $toolCalls,
            ));
            $this->executeToolCalls($toolCalls, $history, $toolCache, $onToolCall);
        }
    }

    /**
     * Executes a batch of tool calls: intra-turn dedup → permission → execute
     * → inject result into the history. Shared by turn() and turnStream().
     *
     * @param ToolCall[] $toolCalls
     * @param array<string, string> $toolCache Mutated by reference
     * @param ?callable(string, string): void $onToolCall
     */
    private function executeToolCalls(
        array $toolCalls,
        MessageHistory $history,
        array &$toolCache,
        ?callable $onToolCall,
    ): void {
        foreach ($toolCalls as $toolCall) {
            $name = $toolCall->getName();
            $args = $toolCall->getArguments();
            $summary = $this->summarizeArgs($args);

            if (null !== $onToolCall) {
                $onToolCall($name, $summary);
            }

            $cacheKey = $name.':'.json_encode($args, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);

            if (isset($toolCache[$cacheKey])) {
                $history->append(Message::ofToolCall(
                    $toolCall,
                    "[already called in this turn, identical result]\n".$toolCache[$cacheKey],
                ));
                continue;
            }

            if (!$this->permissions->ask($name, $args)) {
                $history->append(Message::ofToolCall(
                    $toolCall,
                    'Denied by user. Do not retry this tool with the same arguments.',
                ));
                continue;
            }

            try {
                $toolResult = $this->toolbox->execute($toolCall);
                $content = $this->toolResultConverter->convert($toolResult) ?? '';
                $toolCache[$cacheKey] = $content;
                $history->append(Message::ofToolCall($toolCall, $content));
            } catch (Throwable $e) {
                $history->append(Message::ofToolCall($toolCall, 'ERROR: '.$e->getMessage()));
            }
        }
    }

    private function failOnMaxIterations(MessageHistory $history): string
    {
        $msg = \sprintf(
            'Loop aborted: reached %d iterations without a final response. The agent is diverging. (Override via SFCODE_MAX_ITERATIONS)',
            $this->maxIterations,
        );
        $history->append(Message::ofAssistant($msg));

        return $msg;
    }

    /**
     * Stringify the content of a Result. Depending on the provider and the
     * response type, we may receive a string, an array of parts, or a
     * stringifiable object. A raw `(string)` cast on an array yields "Array"
     * plus a warning: flatten properly.
     */
    private function stringifyContent(mixed $content): string
    {
        if (\is_string($content)) {
            return $content;
        }
        if (\is_array($content)) {
            $parts = [];
            foreach ($content as $part) {
                $parts[] = $this->stringifyContent($part);
            }

            return implode("\n", array_filter($parts, static fn (string $p): bool => '' !== $p));
        }
        if (\is_object($content) && method_exists($content, '__toString')) {
            return (string) $content;
        }
        if (\is_scalar($content) || null === $content) {
            return (string) $content;
        }

        return (string) json_encode($content, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param array<string, mixed> $args
     */
    private function summarizeArgs(array $args): string
    {
        $first = array_key_first($args);
        if (null === $first) {
            return '';
        }
        $val = \is_scalar($args[$first]) ? (string) $args[$first] : (string) json_encode($args[$first]);

        return mb_strlen($val) > 60 ? mb_substr($val, 0, 60).'…' : $val;
    }

    private function accumulateTokens(object $deferred): void
    {
        if (!method_exists($deferred, 'getMetadata')) {
            return;
        }
        $meta = $deferred->getMetadata();
        if (!\is_object($meta) || !method_exists($meta, 'all')) {
            return;
        }
        $all = $meta->all();
        $usage = $all['token_usage'] ?? null;
        if (\is_object($usage)) {
            if (method_exists($usage, 'getPromptTokens')) {
                $this->promptTokens += (int) $usage->getPromptTokens();
            }
            if (method_exists($usage, 'getCompletionTokens')) {
                $this->completionTokens += (int) $usage->getCompletionTokens();
            }
        }
    }
}
