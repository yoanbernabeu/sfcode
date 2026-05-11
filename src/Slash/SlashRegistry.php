<?php

declare(strict_types=1);

namespace Sfcode\Slash;

use Sfcode\Agent\AgentLoop;
use Sfcode\Agent\MessageHistory;
use Sfcode\Console\Renderer;
use Sfcode\Kernel;
use Sfcode\Permission\PermissionManager;
use Sfcode\Permission\PermissionMode;
use Sfcode\Skill\SkillLoader;
use Symfony\AI\Agent\Toolbox\Toolbox;

/**
 * Dispatcher des slash commands.
 *
 * Tout ce qui commence par `/` dans le REPL est intercepté ici *avant*
 * d'aller au LLM. C'est l'équivalent des « méta-commandes » de Claude Code.
 *
 * Volontairement low-tech : un `match` sur le nom de commande, pas
 * d'usine à classes. C'est ce que fait Claude Code en interne.
 */
final class SlashRegistry
{
    public function __construct(private readonly Kernel $kernel)
    {
    }

    /**
     * @return bool false si le REPL doit s'arrêter, true sinon
     */
    public function handle(string $line, MessageHistory $history): bool
    {
        [$cmd, $arg] = array_pad(explode(' ', trim($line), 2), 2, '');
        $renderer = $this->kernel->get(Renderer::class);

        return match ($cmd) {
            '/help'             => $this->help($renderer),
            '/exit', '/quit'    => false,
            '/clear'            => $this->clear($history, $renderer),
            '/auto'             => $this->auto($renderer),
            '/tools'            => $this->tools($renderer),
            '/cost'             => $this->cost($renderer),
            '/model'            => $this->model($arg, $renderer),
            '/init'             => $this->init($history, $renderer),
            '/compact'          => $this->compact($history, $renderer),
            '/skills'           => $this->skills($renderer),
            default             => $this->unknown($cmd, $renderer),
        };
    }

    private function help(Renderer $r): bool
    {
        $r->info(implode("\n", [
            '/help        — cette aide',
            '/exit /quit  — sortir',
            '/clear       — repart d\'un contexte vide',
            '/auto        — bascule en mode auto-allow pour la session',
            '/tools       — liste des tools et règles de permission',
            '/cost        — tokens prompt/completion consommés',
            '/model <id>  — change de modèle (ex: gpt-5, gpt-5-mini)',
            '/init        — l\'agent génère un AGENTS.md pour le projet courant',
            '/compact     — résume l\'historique pour libérer du contexte',
            '/skills      — liste les skills chargées',
        ]));
        return true;
    }

    private function clear(MessageHistory $h, Renderer $r): bool
    {
        $h->reset($this->kernel->get(AgentLoop::class)->systemPrompt());
        $r->info('Contexte vidé.');
        return true;
    }

    private function auto(Renderer $r): bool
    {
        $this->kernel->get(PermissionManager::class)->setMode(PermissionMode::Auto);
        $r->info('Mode auto activé : toutes les actions seront autorisées pour cette session.');
        return true;
    }

    private function tools(Renderer $r): bool
    {
        $perms = $this->kernel->get(PermissionManager::class);
        $toolbox = $this->kernel->get(Toolbox::class);

        foreach ($toolbox->getMap() as $tool) {
            $name = is_array($tool) ? ($tool['name'] ?? '?') : (string) $tool;
            $desc = is_array($tool) ? ($tool['description'] ?? '') : '';
            $rule = $perms->rules()[$name] ?? '—';
            $r->info(sprintf('  %-8s [%s]  %s', $name, $rule, $desc));
        }
        return true;
    }

    private function cost(Renderer $r): bool
    {
        $tok = $this->kernel->get(AgentLoop::class)->tokens();
        $total = $tok['prompt'] + $tok['completion'];
        $r->info(sprintf('Tokens : prompt %d, completion %d, total %d', $tok['prompt'], $tok['completion'], $total));
        return true;
    }

    private function model(string $arg, Renderer $r): bool
    {
        $agent = $this->kernel->get(AgentLoop::class);
        if ($arg === '') {
            $r->info('Modèle actuel : ' . $agent->model());
            return true;
        }
        $agent->setModel($arg);
        $r->info("Modèle changé : {$arg}");
        return true;
    }

    private function init(MessageHistory $h, Renderer $r): bool
    {
        $agent = $this->kernel->get(AgentLoop::class);
        $reply = $agent->turn($h, <<<TXT
Génère un fichier AGENTS.md à la racine du projet courant.
1. Explore d'abord avec ls/glob/read pour comprendre la stack.
2. Rédige un AGENTS.md complet : stack, comment lancer les tests, conventions, points d'entrée.
3. Utilise `write` pour créer le fichier.
4. Confirme en une phrase.
TXT);
        $r->assistant($reply);
        return true;
    }

    private function compact(MessageHistory $h, Renderer $r): bool
    {
        $agent = $this->kernel->get(AgentLoop::class);
        $summary = $agent->turn($h, <<<TXT
Résume notre conversation jusqu'ici en 10 lignes maximum.
Garde : décisions prises, fichiers modifiés, objectif courant, blocages éventuels.
Ne mentionne pas les outils utilisés, juste les résultats.
TXT);

        $h->reset(
            $agent->systemPrompt()
            . "\n\n# Résumé du contexte précédent\n\n"
            . $summary
        );
        $r->info('Contexte compacté.');
        return true;
    }

    private function skills(Renderer $r): bool
    {
        $skills = $this->kernel->get(SkillLoader::class)->all();
        if ($skills === []) {
            $r->info('(aucune skill chargée)');
            return true;
        }
        foreach ($skills as $s) {
            $r->info("  {$s->name} — {$s->description}");
        }
        return true;
    }

    private function unknown(string $cmd, Renderer $r): bool
    {
        $r->error("Slash command inconnue : {$cmd}. Tape /help.");
        return true;
    }
}
