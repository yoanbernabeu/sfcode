<?php

declare(strict_types=1);

namespace Sfcode\Agent;

use Sfcode\Console\Renderer;
use Symfony\AI\Agent\Toolbox\Toolbox;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\PlatformInterface;

/**
 * LE cœur de sfcode : la boucle agentique.
 *
 * Pattern universel à tous les agents (Claude Code, Codex, Aider, …) :
 *
 *   while (true) {
 *       réponse = LLM(historique, tools)
 *       si réponse contient des tool_calls :
 *           pour chaque appel : exécuter, réinjecter le résultat
 *           continuer la boucle
 *       sinon :
 *           c'est la réponse finale → sortie
 *   }
 */
final class AgentLoop
{
    private int $promptTokens = 0;
    private int $completionTokens = 0;

    public function __construct(
        private readonly PlatformInterface $platform,
        private readonly Toolbox $toolbox,
        private readonly Renderer $renderer,
        private string $model = 'gpt-5-mini',
    ) {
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

    /**
     * Un tour utilisateur : on ajoute son message, puis on tourne tant
     * que le LLM réclame des outils. Retourne la réponse texte finale.
     */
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

            // Cas 1 : le LLM veut appeler des tools.
            $toolCalls = method_exists($result, 'getToolCalls') ? ($result->getToolCalls() ?? []) : [];

            if (\count($toolCalls) > 0) {
                $history->append(Message::ofAssistant(toolCalls: $toolCalls));

                foreach ($toolCalls as $call) {
                    $name = $call->getName();
                    $args = (array) $call->getArguments();

                    $this->renderer->info("⏵ {$name}(" . $this->summarizeArgs($args) . ')');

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

            // Cas 2 : réponse texte finale → on sort.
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
        return mb_strlen($val) > 40 ? mb_substr($val, 0, 40) . '…' : $val;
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
