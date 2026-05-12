# SymfonyCode (`sfcode`) — Support de la vidéo

Document de travail à dérouler en tournage. Toutes les commandes et tous les snippets sont copier-collables. Les sections sont numérotées dans l'ordre de la timeline.

---

## 0. Sommaire express des décisions

| Item | Choix |
| --- | --- |
| Format | 1 vidéo unique ~2h, public Symfony tout niveau |
| Périmètre code | Boucle agentique + 6 tools + permissions 3 étages + system prompt dynamique + 10 slash commands + skills |
| Hors scope | MCP, subagents, hooks, compaction avancée, memory, sandbox, TUI riche (outro 2-3 min) |
| Provider LLM | `symfony/ai-platform` multi-provider, démo OpenAI (`gpt-5-mini`), fallback Ollama documenté |
| Squelette | `symfony/console` + DI manuel léger (pas de full Symfony) |
| Nom / binaire | `SymfonyCode` / `sfcode` |
| UX | REPL dès le départ, streaming tokens, markdown léger, tool calls collapsed, single-line |
| Tools | `read`, `write`, `edit`, `bash`, `ls`, `glob` |
| Permissions | Confirm systématique → règles par tool → mode global `/auto` |
| System prompt | Composé dynamiquement, lit `AGENTS.md` (fallback `CLAUDE.md`) du CWD |
| Slash commands | `/help`, `/exit`, `/clear`, `/auto`, `/tools`, `/cost`, `/model`, `/init`, `/compact`, `/skills` |
| Skills | Format 100 % compat Claude Code, cascade project > user, progressive disclosure |
| Sessions | Persistance auto JSON dans `.sfcode/sessions/<id>.json` |
| Codebase démo | [Symfony Demo officiel](https://github.com/symfony/demo) |
| Prérequis | PHP 8.3, ext-curl/mbstring/json, Linux/macOS/WSL2, Composer 2 |
| Distribution | `git clone` + `composer install` + alias shell |
| Repo | `yoanbernabeu/sfcode`, MIT, tags `step-XX-...` par chapitre |
| Identité | Banner ASCII, accent vert Symfony, prompt `❯ `, `AGENTS.md` méta dans le repo |
| Tournage | One-shot, pas de cache LLM, pas de plan B |

---

## 1. Prérequis (à montrer aux 30 premières secondes)

```bash
php -v          # PHP >= 8.3
composer -V     # Composer 2.x
php -m | grep -Ei 'curl|mbstring|json'   # extensions requises
```

Sur Windows : utiliser **WSL2 Ubuntu** (pas Windows natif).

Clé OpenAI à récupérer sur https://platform.openai.com/api-keys, budget annoncé ~5 €.

```bash
export OPENAI_API_KEY="sk-..."   # à mettre dans .env.local pendant la vidéo
```

---

## 2. Timeline de la vidéo

| # | Chapitre | Durée |
| --- | --- | --- |
| 0 | Intro + démo teaser | 5 min |
| 1 | Setup projet | 10 min |
| 2 | Premier appel LLM | 10 min |
| 3 | La boucle agentique | 15 min |
| 4 | Les 6 tools | 20 min |
| 5 | REPL + streaming | 15 min |
| 6 | Permissions (3 étages) | 15 min |
| 7 | System prompt + `AGENTS.md` | 10 min |
| 8 | Slash commands | 15 min |
| 9 | Skills | 15 min |
| 10 | Démo finale sur Symfony Demo | 10 min |
| 11 | Renforcer le harness | 10 min |
| 12 | Outro (MCP, suite, abonnement) | 5 min |

Total ~155 min → 2h avec montage.

---

## Chapitre 0 — Intro et démo teaser

À filmer **après** avoir tourné tout le reste (on connaît le résultat final).

Plan :
1. "Aujourd'hui on construit ce truc-là" → 60 s de démo de `sfcode` sur Symfony Demo
2. Reset terminal, "on repart de zéro"
3. Annonce des prérequis (PHP 8.3, OpenAI, Composer)
4. Annonce du repo `github.com/yoanbernabeu/sfcode` (tags par chapitre)

---

## Chapitre 1 — Setup du projet (10 min)

### 1.1 Création du dossier

```bash
mkdir sfcode && cd sfcode
git init
echo "/vendor/" > .gitignore
echo ".env.local" >> .gitignore
echo "/.sfcode/" >> .gitignore
```

### 1.2 `composer.json`

```bash
composer init --name="yoanbernabeu/sfcode" \
  --type=project --license=MIT \
  --no-interaction --require-dev=phpunit/phpunit:^11
```

Édite `composer.json` pour ajouter les dépendances :

```json
{
    "name": "yoanbernabeu/sfcode",
    "description": "Un agent de code à la Claude Code, écrit en PHP avec Symfony AI",
    "type": "project",
    "license": "MIT",
    "require": {
        "php": ">=8.3",
        "ext-curl": "*",
        "ext-mbstring": "*",
        "ext-json": "*",
        "symfony/console": "^7.1",
        "symfony/ai-platform": "^0.2",
        "symfony/ai-agent": "^0.2",
        "symfony/dotenv": "^7.1",
        "symfony/filesystem": "^7.1",
        "symfony/finder": "^7.1",
        "symfony/process": "^7.1",
        "symfony/yaml": "^7.1",
        "symfony/http-client": "^7.1"
    },
    "autoload": {
        "psr-4": {
            "Sfcode\\": "src/"
        }
    },
    "bin": ["bin/sfcode"]
}
```

```bash
composer update
```

> ℹ️ Si les packages `symfony/ai-platform` / `symfony/ai-agent` ne sont pas trouvés, ajoute le minimum-stability et le composer require approprié — l'écosystème évolue. Vérifier sur https://packagist.org/?query=symfony%2Fai

### 1.3 Structure des dossiers

```bash
mkdir -p bin src/{Command,Agent,Tool,Permission,Slash,Skill,Session,Prompt,Console} prompts
touch bin/sfcode src/Kernel.php
chmod +x bin/sfcode
```

Arbre cible final :

```
sfcode/
├── bin/sfcode                 # entrypoint
├── composer.json
├── prompts/
│   └── system.txt             # system prompt de base
├── src/
│   ├── Kernel.php             # bootstrap & DI manuel
│   ├── Command/
│   │   └── ChatCommand.php    # commande Console principale
│   ├── Agent/
│   │   ├── AgentLoop.php      # LA boucle
│   │   └── MessageHistory.php
│   ├── Tool/
│   │   ├── ReadTool.php
│   │   ├── WriteTool.php
│   │   ├── EditTool.php
│   │   ├── BashTool.php
│   │   ├── LsTool.php
│   │   └── GlobTool.php
│   ├── Permission/
│   │   ├── PermissionManager.php
│   │   └── PermissionMode.php
│   ├── Slash/
│   │   ├── SlashRegistry.php
│   │   └── (handlers/)
│   ├── Skill/
│   │   ├── SkillLoader.php
│   │   └── Skill.php
│   ├── Session/
│   │   └── SessionStore.php
│   ├── Prompt/
│   │   └── SystemPromptBuilder.php
│   └── Console/
│       └── Renderer.php       # streaming + markdown + couleurs
├── AGENTS.md                  # méta : décrit sfcode à un agent
└── README.md
```

### 1.4 `bin/sfcode` — entrypoint minimal

```php
#!/usr/bin/env php
<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Sfcode\Kernel;
use Symfony\Component\Console\Application;
use Symfony\Component\Dotenv\Dotenv;

(new Dotenv())->loadEnv(__DIR__ . '/../.env');

$kernel = new Kernel(__DIR__ . '/..');

$app = new Application('sfcode', '0.1.0');
$app->add($kernel->get(\Sfcode\Command\ChatCommand::class));
$app->setDefaultCommand('chat', true);
$app->run();
```

### 1.5 `src/Kernel.php` — DI manuel léger

```php
<?php

declare(strict_types=1);

namespace Sfcode;

use Sfcode\Agent\AgentLoop;
use Sfcode\Command\ChatCommand;
use Sfcode\Console\Renderer;
use Sfcode\Permission\PermissionManager;
use Sfcode\Permission\PermissionMode;
use Sfcode\Prompt\SystemPromptBuilder;
use Sfcode\Session\SessionStore;
use Sfcode\Skill\SkillLoader;
use Sfcode\Slash\SlashRegistry;
use Sfcode\Tool\BashTool;
use Sfcode\Tool\EditTool;
use Sfcode\Tool\GlobTool;
use Sfcode\Tool\LsTool;
use Sfcode\Tool\ReadTool;
use Sfcode\Tool\WriteTool;
use Symfony\AI\Agent\Toolbox\Toolbox;
use Symfony\AI\Platform\Bridge\OpenAi\PlatformFactory;
use Symfony\AI\Platform\PlatformInterface;

final class Kernel
{
    private array $services = [];

    public function __construct(public readonly string $projectDir)
    {
    }

    public function get(string $id): object
    {
        return $this->services[$id] ??= $this->build($id);
    }

    private function build(string $id): object
    {
        return match ($id) {
            PlatformInterface::class => PlatformFactory::create(
                $_ENV['OPENAI_API_KEY'] ?? throw new \RuntimeException('OPENAI_API_KEY manquante')
            ),
            Renderer::class => new Renderer(),
            PermissionManager::class => new PermissionManager(
                $this->get(Renderer::class),
                PermissionMode::Default_
            ),
            SessionStore::class => new SessionStore(getcwd() . '/.sfcode/sessions'),
            SystemPromptBuilder::class => new SystemPromptBuilder(
                $this->projectDir . '/prompts/system.txt'
            ),
            SkillLoader::class => new SkillLoader([
                getcwd() . '/.sfcode/skills',
                ($_SERVER['HOME'] ?? '~') . '/.sfcode/skills',
            ]),
            Toolbox::class => new Toolbox([
                new ReadTool(),
                new WriteTool(),
                new EditTool(),
                new BashTool(),
                new LsTool(),
                new GlobTool(),
            ]),
            AgentLoop::class => new AgentLoop(
                $this->get(PlatformInterface::class),
                $this->get(Toolbox::class),
                $this->get(PermissionManager::class),
                $this->get(SystemPromptBuilder::class),
                $this->get(SkillLoader::class),
                $this->get(Renderer::class),
            ),
            SlashRegistry::class => new SlashRegistry($this),
            ChatCommand::class => new ChatCommand(
                $this->get(AgentLoop::class),
                $this->get(SessionStore::class),
                $this->get(SlashRegistry::class),
                $this->get(Renderer::class),
            ),
            default => throw new \RuntimeException("Service inconnu: $id"),
        };
    }
}
```

> ✅ Tag git : `step-01-setup`

---

## Chapitre 2 — Premier appel LLM (10 min)

Objectif : créer la `ChatCommand` minimale qui envoie un message à OpenAI et affiche la réponse. Pas encore de tools, pas encore de boucle.

### 2.1 `.env.example` puis `.env.local`

```bash
cat > .env.example <<'EOF'
OPENAI_API_KEY=
SFCODE_MODEL=gpt-5-mini
EOF
cp .env.example .env.local
# Édite .env.local et colle ta clé
```

### 2.2 `src/Console/Renderer.php` — version minimale

```php
<?php

declare(strict_types=1);

namespace Sfcode\Console;

use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

final class Renderer
{
    private ?SymfonyStyle $io = null;

    public function attach(SymfonyStyle $io): void
    {
        $this->io = $io;
    }

    public function user(string $text): void
    {
        $this->io->writeln("<fg=green>❯</> $text");
    }

    public function assistant(string $text): void
    {
        $this->io->writeln("<fg=cyan>●</> $text");
    }

    public function info(string $text): void
    {
        $this->io->writeln("<fg=gray>$text</>");
    }

    public function error(string $text): void
    {
        $this->io->writeln("<fg=red>✗ $text</>");
    }

    public function banner(): void
    {
        $this->io->writeln(<<<TXT
<fg=green>
  ___ ___ ___ ___ ___  ___
 / __| __/ __/ _ \\ \\/ _ \\/ _ \\
 \\__ \\ _| (_| (_) |  __/ (_) |
 |___/_| \\___\\___/ \\___|\\___/
</>
<fg=gray>SymfonyCode v0.1 — tape /help pour la liste des commandes</>
TXT);
    }
}
```

### 2.3 `src/Command/ChatCommand.php` — version 1 (one-shot)

```php
<?php

declare(strict_types=1);

namespace Sfcode\Command;

use Sfcode\Console\Renderer;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'chat', description: 'Démarre une session sfcode')]
final class ChatCommand extends Command
{
    public function __construct(
        private readonly PlatformInterface $platform,
        private readonly Renderer $renderer,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('prompt', InputArgument::OPTIONAL, 'Prompt one-shot (sinon REPL)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $this->renderer->attach($io);
        $this->renderer->banner();

        $model = $_ENV['SFCODE_MODEL'] ?? 'gpt-5-mini';
        $userPrompt = $input->getArgument('prompt') ?? $io->ask('❯');

        $messages = new MessageBag(
            Message::forSystem('Tu es sfcode, un assistant de code concis.'),
            Message::ofUser($userPrompt),
        );

        $result = $this->platform->invoke($model, $messages)->getResult();
        $this->renderer->assistant($result->getContent());

        return Command::SUCCESS;
    }
}
```

### 2.4 Premier test

```bash
php bin/sfcode "Donne-moi 3 idées de noms pour un projet Symfony"
```

> 🎬 Moment vidéo clé : ce premier "ça parle", c'est le déclic. Insister 30 s : "vous voyez, on a juste envoyé un texte à une API et on affiche la réponse. Tout ce qui suit, c'est faire en sorte que ce truc puisse *agir*."

> ✅ Tag git : `step-02-first-call`

---

## Chapitre 3 — La boucle agentique (15 min)

C'est **le** chapitre clé. On code l'agent loop à la main, sans utiliser `Symfony\AI\Agent\Agent` (qui masque tout). On utilise juste `PlatformInterface` comme couche de transport.

### 3.1 `src/Agent/MessageHistory.php`

```php
<?php

declare(strict_types=1);

namespace Sfcode\Agent;

use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;

final class MessageHistory
{
    private MessageBag $bag;

    public function __construct(string $systemPrompt)
    {
        $this->bag = new MessageBag(Message::forSystem($systemPrompt));
    }

    public function append(Message $m): void
    {
        $this->bag->add($m);
    }

    public function bag(): MessageBag
    {
        return $this->bag;
    }

    public function reset(string $systemPrompt): void
    {
        $this->bag = new MessageBag(Message::forSystem($systemPrompt));
    }
}
```

### 3.2 `src/Agent/AgentLoop.php` — le cœur

```php
<?php

declare(strict_types=1);

namespace Sfcode\Agent;

use Sfcode\Console\Renderer;
use Sfcode\Permission\PermissionManager;
use Sfcode\Prompt\SystemPromptBuilder;
use Sfcode\Skill\SkillLoader;
use Symfony\AI\Agent\Toolbox\Toolbox;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\PlatformInterface;

final class AgentLoop
{
    private int $promptTokens = 0;
    private int $completionTokens = 0;

    public function __construct(
        private readonly PlatformInterface $platform,
        private readonly Toolbox $toolbox,
        private readonly PermissionManager $permissions,
        private readonly SystemPromptBuilder $systemPrompt,
        private readonly SkillLoader $skills,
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

    public function tokens(): array
    {
        return ['prompt' => $this->promptTokens, 'completion' => $this->completionTokens];
    }

    /**
     * Lance un tour utilisateur : ajoute le message, puis boucle tant que le LLM
     * demande des tool calls. S'arrête quand le LLM rend une réponse finale.
     */
    public function turn(MessageHistory $history, string $userInput): string
    {
        $history->append(Message::ofUser($userInput));

        while (true) {
            $result = $this->platform->invoke($this->model, $history->bag(), [
                'tools' => $this->toolbox->getMap(), // schémas des tools
            ])->getResult();

            $this->accumulateTokens($result);

            // Cas 1 : le LLM veut appeler des tools
            $toolCalls = $result->getToolCalls() ?? [];
            if (\count($toolCalls) > 0) {
                $history->append(Message::ofAssistant(toolCalls: $toolCalls));

                foreach ($toolCalls as $call) {
                    $name = $call->getName();
                    $args = $call->getArguments();

                    if (!$this->permissions->ask($name, $args)) {
                        $history->append(Message::forToolResult($call->getId(), 'Refusé par l\'utilisateur'));
                        continue;
                    }

                    $this->renderer->info("⏵ {$name}(" . $this->summarizeArgs($args) . ')');

                    try {
                        $output = $this->toolbox->execute($name, $args);
                        $history->append(Message::forToolResult($call->getId(), (string) $output));
                    } catch (\Throwable $e) {
                        $this->renderer->error("✗ {$name}: " . $e->getMessage());
                        $history->append(Message::forToolResult($call->getId(), 'ERREUR: ' . $e->getMessage()));
                    }
                }

                continue; // on relance la boucle, le LLM va lire les résultats
            }

            // Cas 2 : réponse finale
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
        $val = (string) $args[$first];
        return mb_strlen($val) > 40 ? mb_substr($val, 0, 40) . '…' : $val;
    }

    private function accumulateTokens(mixed $result): void
    {
        // Selon la version de Symfony AI : getMetadata()->getUsage() ou équivalent
        $usage = method_exists($result, 'getMetadata') ? $result->getMetadata() : null;
        if ($usage && isset($usage['usage'])) {
            $this->promptTokens += (int) ($usage['usage']['prompt_tokens'] ?? 0);
            $this->completionTokens += (int) ($usage['usage']['completion_tokens'] ?? 0);
        }
    }
}
```

> ⚠️ Les méthodes `getToolCalls()`, `Message::forToolResult()`, `Toolbox::getMap()` / `execute()` reflètent l'API courante de Symfony AI v0.2. Si une signature diverge sur ta version, voir https://symfony.com/doc/current/ai/index.html et adapter.

### 3.3 Test avec un seul tool factice

Crée temporairement un fichier `src/Tool/TimeTool.php` :

```php
<?php

declare(strict_types=1);

namespace Sfcode\Tool;

use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool('current_time', 'Retourne la date et heure courante au format ISO 8601')]
final class TimeTool
{
    public function __invoke(): string
    {
        return (new \DateTimeImmutable())->format(\DATE_ATOM);
    }
}
```

Branche-le temporairement dans `Kernel::build()` → branche `Toolbox::class`.

Puis :

```bash
php bin/sfcode "Quelle heure est-il ?"
```

> 🎬 Moment vidéo : montrer le terminal qui affiche `⏵ current_time()` AVANT la réponse finale. C'est *visible* que l'agent a fait deux allers-retours.

> ✅ Tag git : `step-03-agent-loop`

---

## Chapitre 4 — Les 6 tools (20 min)

Chaque tool en une classe avec `#[AsTool]`. On code dans l'ordre lecture → écriture → exécution.

### 4.1 `src/Tool/ReadTool.php`

```php
<?php

declare(strict_types=1);

namespace Sfcode\Tool;

use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool('read', 'Lit un fichier texte depuis le système de fichiers')]
final class ReadTool
{
    public function __invoke(
        string $path,
        int $offset = 0,
        int $limit = 2000,
    ): string {
        $real = realpath($path) ?: $path;
        if (!is_file($real)) {
            return "ERREUR: fichier introuvable: $path";
        }
        $lines = file($real, FILE_IGNORE_NEW_LINES);
        $slice = \array_slice($lines, $offset, $limit);

        $out = '';
        foreach ($slice as $i => $line) {
            $n = $offset + $i + 1;
            $out .= sprintf("%5d\t%s\n", $n, $line);
        }
        return $out !== '' ? $out : '(fichier vide)';
    }
}
```

### 4.2 `src/Tool/WriteTool.php`

```php
<?php

declare(strict_types=1);

namespace Sfcode\Tool;

use Symfony\AI\Agent\Toolbox\Attribute\AsTool;
use Symfony\Component\Filesystem\Filesystem;

#[AsTool('write', 'Crée ou écrase un fichier avec le contenu fourni')]
final class WriteTool
{
    public function __invoke(string $path, string $content): string
    {
        (new Filesystem())->dumpFile($path, $content);
        return "Écrit " . strlen($content) . " octets dans $path";
    }
}
```

### 4.3 `src/Tool/EditTool.php`

```php
<?php

declare(strict_types=1);

namespace Sfcode\Tool;

use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool('edit', 'Remplacement EXACT d\'une chaîne par une autre dans un fichier. La chaîne old_string doit être unique dans le fichier.')]
final class EditTool
{
    public function __invoke(string $path, string $old_string, string $new_string): string
    {
        if (!is_file($path)) {
            return "ERREUR: $path introuvable";
        }
        $content = file_get_contents($path);
        $count = substr_count($content, $old_string);

        if ($count === 0) {
            return "ERREUR: old_string introuvable dans $path";
        }
        if ($count > 1) {
            return "ERREUR: old_string apparaît $count fois — fournir un contexte plus large pour rendre unique";
        }

        $new = str_replace($old_string, $new_string, $content);
        file_put_contents($path, $new);
        return "OK: 1 remplacement dans $path";
    }
}
```

### 4.4 `src/Tool/BashTool.php`

```php
<?php

declare(strict_types=1);

namespace Sfcode\Tool;

use Symfony\AI\Agent\Toolbox\Attribute\AsTool;
use Symfony\Component\Process\Process;

#[AsTool('bash', 'Exécute une commande shell dans le répertoire courant. Timeout 60 s.')]
final class BashTool
{
    public function __invoke(string $command, int $timeout = 60): string
    {
        $process = Process::fromShellCommandline($command, getcwd(), null, null, $timeout);
        $process->run();

        $stdout = trim($process->getOutput());
        $stderr = trim($process->getErrorOutput());
        $code = $process->getExitCode();

        return implode("\n", array_filter([
            "exit_code: $code",
            $stdout !== '' ? "stdout:\n$stdout" : null,
            $stderr !== '' ? "stderr:\n$stderr" : null,
        ]));
    }
}
```

### 4.5 `src/Tool/LsTool.php`

```php
<?php

declare(strict_types=1);

namespace Sfcode\Tool;

use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool('ls', 'Liste les fichiers et dossiers d\'un répertoire')]
final class LsTool
{
    public function __invoke(string $path = '.'): string
    {
        if (!is_dir($path)) {
            return "ERREUR: $path n'est pas un dossier";
        }
        $items = scandir($path) ?: [];
        $items = array_values(array_diff($items, ['.', '..']));
        sort($items);

        $out = '';
        foreach ($items as $item) {
            $full = $path . DIRECTORY_SEPARATOR . $item;
            $out .= (is_dir($full) ? "📁 " : "📄 ") . $item . "\n";
        }
        return $out !== '' ? $out : '(répertoire vide)';
    }
}
```

### 4.6 `src/Tool/GlobTool.php`

```php
<?php

declare(strict_types=1);

namespace Sfcode\Tool;

use Symfony\AI\Agent\Toolbox\Attribute\AsTool;
use Symfony\Component\Finder\Finder;

#[AsTool('glob', 'Trouve des fichiers via un motif (ex: **/*.php). Max 200 résultats.')]
final class GlobTool
{
    public function __invoke(string $pattern, string $path = '.'): string
    {
        $finder = (new Finder())
            ->in($path)
            ->name(basename($pattern))
            ->files()
            ->sortByName()
            ->ignoreDotFiles(true)
            ->ignoreVCS(true);

        // path/**/foo prend le path comme base d'arborescence
        if (str_contains($pattern, '/')) {
            $finder->path(dirname($pattern));
        }

        $out = [];
        $i = 0;
        foreach ($finder as $file) {
            $out[] = $file->getRelativePathname();
            if (++$i >= 200) break;
        }
        return $out ? implode("\n", $out) : '(aucun match)';
    }
}
```

### 4.7 Test après chaque tool

Toujours le même pattern :

```bash
php bin/sfcode "Liste les fichiers PHP dans src/"
php bin/sfcode "Lis composer.json et dis-moi quelles dépendances Symfony AI sont utilisées"
php bin/sfcode "Crée un fichier hello.txt qui contient Bonjour Yoan"
```

> 🎬 Moment vidéo : à chaque tool ajouté, faire un test concret. Le viewer voit la palette s'enrichir.

> ✅ Tag git : `step-04-tools`

---

## Chapitre 5 — REPL + streaming (15 min)

On transforme la commande one-shot en REPL. Et on ajoute le streaming + l'affichage compact des tool calls.

### 5.1 Modifier `ChatCommand` pour le mode REPL

```php
<?php

declare(strict_types=1);

namespace Sfcode\Command;

use Sfcode\Agent\AgentLoop;
use Sfcode\Agent\MessageHistory;
use Sfcode\Console\Renderer;
use Sfcode\Session\SessionStore;
use Sfcode\Slash\SlashRegistry;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'chat', description: 'Démarre une session sfcode')]
final class ChatCommand extends Command
{
    public function __construct(
        private readonly AgentLoop $agent,
        private readonly SessionStore $sessions,
        private readonly SlashRegistry $slash,
        private readonly Renderer $renderer,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('prompt', InputArgument::OPTIONAL, 'Prompt one-shot (sinon REPL)')
            ->addOption('resume', null, InputOption::VALUE_OPTIONAL, 'Reprend une session', false);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $this->renderer->attach($io);
        $this->renderer->banner();

        $history = $this->sessions->resume($input->getOption('resume'))
            ?? new MessageHistory($this->agent->systemPrompt());

        // Mode one-shot
        if ($prompt = $input->getArgument('prompt')) {
            $this->runTurn($history, $prompt);
            $this->sessions->save($history);
            return Command::SUCCESS;
        }

        // Mode REPL
        $helper = $this->getHelper('question');
        while (true) {
            $question = new Question("<fg=green>❯</> ");
            $input_text = $helper->ask($input, $output, $question);
            if ($input_text === null || $input_text === '') {
                continue;
            }

            if (str_starts_with($input_text, '/')) {
                $continue = $this->slash->handle($input_text, $history);
                if (!$continue) {
                    break;
                }
                continue;
            }

            $this->runTurn($history, $input_text);
            $this->sessions->save($history);
        }

        $this->renderer->info('À bientôt.');
        return Command::SUCCESS;
    }

    private function runTurn(MessageHistory $history, string $userInput): void
    {
        try {
            $reply = $this->agent->turn($history, $userInput);
            $this->renderer->assistant($reply);
        } catch (\Throwable $e) {
            $this->renderer->error($e->getMessage());
        }
    }
}
```

### 5.2 Streaming et rendu Markdown léger

Pour le streaming, deux approches selon ce que ta version de `symfony/ai-platform` expose :

**Option A — la Platform expose une méthode `stream()`** :

```php
// Dans AgentLoop::turn(), remplacer $platform->invoke() par stream()
foreach ($this->platform->stream($this->model, $history->bag(), [...]) as $chunk) {
    $this->renderer->streamChunk($chunk->getDelta());
}
```

**Option B — fallback : on simule le streaming par lignes**

Le rendu reste fluide. À ajouter dans `Renderer` :

```php
public function streamChunk(string $delta): void
{
    echo $delta;
    flush();
}

public function streamEnd(): void
{
    echo "\n";
}
```

Pour le **markdown léger** (blocs ```` ``` ````), un parser minimal :

```php
// dans Renderer
public function renderMarkdown(string $text): string
{
    return preg_replace_callback(
        '/```(\w+)?\n(.*?)```/s',
        fn ($m) => "\n<fg=gray>```{$m[1]}</>\n<fg=cyan>{$m[2]}</><fg=gray>```</>\n",
        $text
    );
}
```

### 5.3 Tool calls collapsed

Déjà géré dans `AgentLoop` : on affiche `⏵ read(src/Foo.php)` en gris **avant** l'exécution, et le résultat n'est affiché que si erreur.

### 5.4 Test REPL

```bash
php bin/sfcode
# tape : Liste les commandes Symfony disponibles
# tape : /exit
```

> ✅ Tag git : `step-05-repl`

---

## Chapitre 6 — Permissions (3 étages) (15 min)

Construction pédagogique en trois temps.

### 6.1 `src/Permission/PermissionMode.php`

```php
<?php

declare(strict_types=1);

namespace Sfcode\Permission;

enum PermissionMode: string
{
    case Default_ = 'default';   // règles par tool
    case Auto = 'auto';          // tout passe
    case Confirm = 'confirm';    // tout demande
}
```

### 6.2 `src/Permission/PermissionManager.php`

```php
<?php

declare(strict_types=1);

namespace Sfcode\Permission;

use Sfcode\Console\Renderer;

final class PermissionManager
{
    /** @var array<string, 'allow'|'ask'|'deny'> */
    private array $rules = [
        'read'  => 'allow',
        'ls'    => 'allow',
        'glob'  => 'allow',
        'write' => 'ask',
        'edit'  => 'ask',
        'bash'  => 'ask',
    ];

    public function __construct(
        private readonly Renderer $renderer,
        private PermissionMode $mode,
    ) {
    }

    public function mode(): PermissionMode { return $this->mode; }
    public function setMode(PermissionMode $m): void { $this->mode = $m; }
    public function rules(): array { return $this->rules; }

    public function ask(string $tool, array $args): bool
    {
        $rule = match ($this->mode) {
            PermissionMode::Auto    => 'allow',
            PermissionMode::Confirm => 'ask',
            PermissionMode::Default_ => $this->rules[$tool] ?? 'ask',
        };

        if ($rule === 'allow') return true;
        if ($rule === 'deny')  return false;

        // ask
        $preview = json_encode($args, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $this->renderer->info("⚠ {$tool}({$preview})");
        $response = readline('  Autoriser ? [y/N/a] ');
        if (strtolower(trim((string) $response)) === 'a') {
            $this->mode = PermissionMode::Auto;
            return true;
        }
        return strtolower(trim((string) $response)) === 'y';
    }
}
```

> 🎬 Narration vidéo :
> 1. D'abord montrer `PermissionMode::Confirm` (tout demande) → on voit l'approval fatigue arriver.
> 2. Repasser en `Default_` → seules les écritures demandent.
> 3. Montrer `/auto` (`PermissionMode::Auto`) qui débloque tout pour la session.

> ✅ Tag git : `step-06-permissions`

---

## Chapitre 7 — System prompt dynamique + `AGENTS.md` (10 min)

### 7.1 `prompts/system.txt`

```text
Tu es sfcode, un assistant de code en CLI.

Ton rôle :
- Aider l'utilisateur à lire, modifier, exécuter du code.
- Utiliser les outils disponibles plutôt que d'inventer.
- Toujours préférer `read` avant de proposer une modif.
- Pour modifier un fichier, préférer `edit` (remplacement exact) à `write` (réécriture totale).
- Avant d'exécuter une commande shell potentiellement destructive, expliquer ce qu'elle va faire.

Style :
- Réponses concises, françaises, ton direct.
- Pas de markdown lourd dans le terminal.
- Si l'utilisateur dit "fais X", commence par agir, n'explique pas avant de faire.

Contexte injecté à chaud :
- Répertoire de travail : {{cwd}}
- Date : {{date}}
- OS : {{os}}
- Tools disponibles : {{tools}}
- Skills disponibles : {{skills}}

{{agents_md}}
```

### 7.2 `src/Prompt/SystemPromptBuilder.php`

```php
<?php

declare(strict_types=1);

namespace Sfcode\Prompt;

use Sfcode\Skill\SkillLoader;
use Symfony\AI\Agent\Toolbox\Toolbox;

final class SystemPromptBuilder
{
    public function __construct(private readonly string $templatePath)
    {
    }

    public function build(Toolbox $toolbox, SkillLoader $skills): string
    {
        $tpl = file_get_contents($this->templatePath);

        $cwd = getcwd();
        $agentsMd = $this->loadProjectFile($cwd);
        $tools = array_map(
            fn ($t) => '- ' . $t['name'] . ' : ' . $t['description'],
            $toolbox->getMap()
        );
        $skillList = array_map(
            fn ($s) => '- ' . $s->name . ' : ' . $s->description,
            $skills->all()
        );

        return strtr($tpl, [
            '{{cwd}}'        => $cwd,
            '{{date}}'       => (new \DateTimeImmutable())->format('Y-m-d'),
            '{{os}}'         => PHP_OS_FAMILY,
            '{{tools}}'      => "\n" . implode("\n", $tools),
            '{{skills}}'     => $skillList ? "\n" . implode("\n", $skillList) : ' (aucune)',
            '{{agents_md}}'  => $agentsMd,
        ]);
    }

    private function loadProjectFile(string $cwd): string
    {
        foreach (['AGENTS.md', 'CLAUDE.md'] as $name) {
            $f = $cwd . '/' . $name;
            if (is_file($f)) {
                return "Instructions projet ($name) :\n---\n" . file_get_contents($f) . "\n---";
            }
        }
        return '';
    }
}
```

Brancher dans `AgentLoop` :

```php
// dans AgentLoop, ajouter méthode
public function systemPrompt(): string
{
    return $this->systemPrompt->build($this->toolbox, $this->skills);
}
```

Et dans `ChatCommand::execute()`, l'historique initial utilise déjà ce prompt via `$this->agent->systemPrompt()`.

> ✅ Tag git : `step-07-prompt`

---

## Chapitre 8 — Slash commands (15 min)

### 8.1 `src/Slash/SlashRegistry.php`

```php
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

final class SlashRegistry
{
    public function __construct(private readonly Kernel $kernel)
    {
    }

    /** Retourne false si le REPL doit s'arrêter. */
    public function handle(string $line, MessageHistory $history): bool
    {
        [$cmd, $arg] = array_pad(explode(' ', trim($line), 2), 2, '');
        $renderer = $this->kernel->get(Renderer::class);

        return match ($cmd) {
            '/help'    => $this->help($renderer),
            '/exit', '/quit' => false,
            '/clear'   => $this->clear($history, $renderer),
            '/auto'    => $this->auto($renderer),
            '/tools'   => $this->tools($renderer),
            '/cost'    => $this->cost($renderer),
            '/model'   => $this->model($arg, $renderer),
            '/init'    => $this->init($history, $renderer),
            '/compact' => $this->compact($history, $renderer),
            '/skills'  => $this->skills($renderer),
            default    => $this->unknown($cmd, $renderer),
        };
    }

    private function help(Renderer $r): bool
    {
        $r->info(implode("\n", [
            '/help        — cette aide',
            '/exit /quit  — sortir',
            '/clear       — repart avec un contexte vide',
            '/auto        — bascule en mode auto-allow',
            '/tools       — liste les tools et leur état',
            '/cost        — coût et tokens consommés',
            '/model <id>  — change de modèle',
            '/init        — génère un AGENTS.md pour le projet courant',
            '/compact     — résume l\'historique pour libérer du contexte',
            '/skills      — liste les skills chargées',
        ]));
        return true;
    }

    private function clear(MessageHistory $h, Renderer $r): bool
    {
        $agent = $this->kernel->get(AgentLoop::class);
        $h->reset($agent->systemPrompt());
        $r->info('Contexte vidé.');
        return true;
    }

    private function auto(Renderer $r): bool
    {
        $this->kernel->get(PermissionManager::class)->setMode(PermissionMode::Auto);
        $r->info('Mode auto activé (toutes les actions seront autorisées).');
        return true;
    }

    private function tools(Renderer $r): bool
    {
        $perms = $this->kernel->get(PermissionManager::class);
        foreach ($this->kernel->get(Toolbox::class)->getMap() as $t) {
            $name = $t['name'];
            $rule = $perms->rules()[$name] ?? '—';
            $r->info(sprintf('%-8s [%s]  %s', $name, $rule, $t['description']));
        }
        return true;
    }

    private function cost(Renderer $r): bool
    {
        $tok = $this->kernel->get(AgentLoop::class)->tokens();
        $r->info(sprintf('Tokens : prompt %d, completion %d', $tok['prompt'], $tok['completion']));
        return true;
    }

    private function model(string $arg, Renderer $r): bool
    {
        if ($arg === '') {
            $r->info('Modèle actuel : ' . $this->kernel->get(AgentLoop::class)->model());
            return true;
        }
        $this->kernel->get(AgentLoop::class)->setModel($arg);
        $r->info("Modèle changé pour $arg");
        return true;
    }

    private function init(MessageHistory $h, Renderer $r): bool
    {
        $agent = $this->kernel->get(AgentLoop::class);
        $reply = $agent->turn($h, "Génère un fichier AGENTS.md à la racine décrivant ce projet (stack, conventions, comment lancer les tests, points d'entrée). Utilise les tools read/ls/glob d'abord pour explorer, puis write pour créer AGENTS.md.");
        $r->assistant($reply);
        return true;
    }

    private function compact(MessageHistory $h, Renderer $r): bool
    {
        $agent = $this->kernel->get(AgentLoop::class);
        $summary = $agent->turn($h, "Résume notre conversation jusqu'ici en 10 lignes max. Garde les décisions, les fichiers modifiés et le but courant.");
        $h->reset($agent->systemPrompt() . "\n\nRésumé du contexte précédent :\n" . $summary);
        $r->info('Contexte compacté.');
        return true;
    }

    private function skills(Renderer $r): bool
    {
        $skills = $this->kernel->get(SkillLoader::class)->all();
        if (!$skills) {
            $r->info('(aucune skill)');
            return true;
        }
        foreach ($skills as $s) {
            $r->info('- ' . $s->name . ' : ' . $s->description);
        }
        return true;
    }

    private function unknown(string $cmd, Renderer $r): bool
    {
        $r->error("Slash command inconnue : $cmd. Tape /help.");
        return true;
    }
}
```

> ✅ Tag git : `step-08-slash`

---

## Chapitre 9 — Skills (15 min)

### 9.1 `src/Skill/Skill.php`

```php
<?php

declare(strict_types=1);

namespace Sfcode\Skill;

final class Skill
{
    public function __construct(
        public readonly string $name,
        public readonly string $description,
        public readonly string $path,           // dossier de la skill
        public readonly ?array $allowedTools = null,
    ) {
    }

    public function readBody(): string
    {
        return file_get_contents($this->path . '/SKILL.md');
    }
}
```

### 9.2 `src/Skill/SkillLoader.php`

```php
<?php

declare(strict_types=1);

namespace Sfcode\Skill;

use Symfony\Component\Finder\Finder;
use Symfony\Component\Yaml\Yaml;

final class SkillLoader
{
    /** @var Skill[] */
    private array $skills = [];
    private bool $loaded = false;

    public function __construct(private readonly array $paths)
    {
    }

    /** @return Skill[] */
    public function all(): array
    {
        if (!$this->loaded) {
            $this->load();
        }
        return $this->skills;
    }

    public function find(string $name): ?Skill
    {
        foreach ($this->all() as $s) {
            if ($s->name === $name) return $s;
        }
        return null;
    }

    private function load(): void
    {
        foreach ($this->paths as $dir) {
            if (!is_dir($dir)) continue;

            foreach ((new Finder())->in($dir)->files()->name('SKILL.md')->depth('< 3') as $file) {
                $skill = $this->parse($file->getPath(), $file->getContents());
                if ($skill && !$this->find($skill->name)) {
                    $this->skills[] = $skill;
                }
            }
        }
        $this->loaded = true;
    }

    private function parse(string $dir, string $content): ?Skill
    {
        if (!preg_match('/^---\n(.+?)\n---/s', $content, $m)) {
            return null;
        }
        $meta = Yaml::parse($m[1]);
        if (!isset($meta['name'], $meta['description'])) {
            return null;
        }
        return new Skill(
            name: (string) $meta['name'],
            description: (string) $meta['description'],
            path: $dir,
            allowedTools: $meta['allowed-tools'] ?? null,
        );
    }
}
```

### 9.3 Tool `skill` (progressive disclosure)

`src/Tool/SkillTool.php` :

```php
<?php

declare(strict_types=1);

namespace Sfcode\Tool;

use Sfcode\Skill\SkillLoader;
use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool('skill', 'Charge le contenu complet d\'une skill par son nom')]
final class SkillTool
{
    public function __construct(private readonly SkillLoader $loader)
    {
    }

    public function __invoke(string $name): string
    {
        $skill = $this->loader->find($name);
        if (!$skill) {
            return "ERREUR: skill '$name' introuvable";
        }
        return $skill->readBody();
    }
}
```

Le `SystemPromptBuilder` injecte déjà la liste `name : description` dans le system prompt → l'agent voit ce qui existe et appelle `skill(name)` quand il en a besoin.

### 9.4 Skill exemple : `php-commit`

```bash
mkdir -p .sfcode/skills/php-commit
cat > .sfcode/skills/php-commit/SKILL.md <<'EOF'
---
name: php-commit
description: Rédige un message de commit pour un projet PHP/Symfony selon la convention Emoji-Log.
---

# Convention de commit

Préfixer le message par un emoji selon le type :

| Emoji | Type | Usage |
|---|---|---|
| 📦 | NEW | Nouvelle feature |
| 👌 | IMPROVE | Amélioration d'une feature existante |
| 🐛 | FIX | Correction de bug |
| 📖 | DOC | Documentation seulement |
| 🚀 | RELEASE | Tag de version |
| ✅ | TEST | Tests uniquement |

Format : `EMOJI TYPE: <description impérative en français, ~50 chars>`

Si plusieurs fichiers : ajouter un corps multi-ligne expliquant le pourquoi.
EOF
```

Démo : `php bin/sfcode` puis `Fais-moi un commit message pour mes derniers changements`. L'agent va appeler `skill(php-commit)` puis `bash(git diff --stat)` puis composer le message.

> ✅ Tag git : `step-09-skills`

---

## Chapitre 10 — Démo finale sur Symfony Demo (10 min)

### 10.1 Setup

```bash
cd ~/Code
git clone https://github.com/symfony/demo symfony-demo
cd symfony-demo
composer install
symfony serve -d   # ou php -S localhost:8000 -t public/
```

### 10.2 Lancer `sfcode` dedans

```bash
~/Code/sfcode/bin/sfcode
```

### 10.3 Scénario de démo (micro-features simples)

Trois demandes courtes à enchaîner dans la même session :

1. **Init** :
   ```
   ❯ /init
   ```
   → l'agent explore et écrit un `AGENTS.md` du projet Symfony Demo.

2. **Ajouter un champ** :
   ```
   ❯ Sur l'entité Comment, ajoute un champ booléen `isPinned` avec un getter/setter, et propose la migration Doctrine si tu sais comment.
   ```

3. **Endpoint commentaires** :
   ```
   ❯ Ajoute un endpoint GET /api/posts/{slug}/comments qui retourne en JSON les commentaires du post (id, author, content, publishedAt). Pas d'auth, juste lecture.
   ```

4. **Vérif** :
   ```
   ❯ /cost
   ```
   → affiche les tokens consommés.

> 🎬 Une fois l'enregistrement fini, tu peux montrer un appel curl à l'endpoint qui marche (ou pas — c'est de la vraie démo).

> ✅ Tag git : `step-10-final-demo`

---

## Chapitre 11 — Renforcer le harness (10 min)

### Pourquoi ce chapitre

À la fin de la démo précédente, l'agent fait son job mais on observe un comportement typique d'un harness minimaliste : il **spam le tool `glob`** par sous-dossier alors qu'un seul appel récursif suffit. C'est le bon moment pour montrer ce qui distingue un *vrai* harness d'un simple `while(true) { LLM($history) }` : **les garde-fous structurels**.

On ajoute trois renforcements, du plus soft au plus dur :

1. **Description du tool plus précise** — la doc du tool est lue à chaque turn par le LLM.
2. **Déduplication intra-turn** — si le LLM rappelle le même tool avec les mêmes arguments dans le même turn, on lui resert le cache au lieu de re-exécuter.
3. **Plafond d'itérations** — safety net contre la divergence : si la boucle dépasse N itérations sans converger, on stoppe.

### 11.1 Description du `glob` plus précise

`src/Tool/GlobTool.php` — remplace l'attribut `#[AsTool]` :

```php
#[AsTool(
    'glob',
    'Trouve des fichiers par motif, récursivement depuis la racine du projet. UN SEUL appel couvre toute l\'arborescence — n\'appelle pas par sous-dossier. Exemples : "*.php" (tous les .php du repo), "**/*.twig", "src/Controller/*.php". Max 200 résultats.'
)]
```

**À dire à l'oral** : la description d'un tool est envoyée au LLM **à chaque turn**, contrairement aux exemples du system prompt qui se diluent dans le contexte. Mettre les règles importantes sur l'usage d'un tool **dans sa description** est le levier le plus efficace.

### 11.2 Déduplication intra-turn dans `AgentLoop`

Dans `src/Agent/AgentLoop.php`, modifier `turn()` :

```php
public function turn(MessageHistory $history, string $userInput): string
{
    $history->append(Message::ofUser($userInput));

    // Cache de déduplication intra-turn : (tool_name + args sérialisés) → résultat.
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

        if ($result instanceof ToolCallResult) {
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

        $text = (string) $result->getContent();
        $history->append(Message::ofAssistant($text));
        return $text;
    }
}
```

**À dire à l'oral** :
- La clé de cache `tool_name + json(args)` rend la dédup déterministe et indépendante de l'ordre des clés tant qu'on n'a pas d'objets imbriqués chelous (PHP préserve l'ordre d'insertion dans `json_encode`).
- Le hint `[déjà appelé dans ce turn, résultat identique]` est important : sans ça le LLM ne comprend pas pourquoi il revoit le même résultat et risque de reboucler.
- Le cache est **par turn**, pas global : on veut que l'agent puisse re-lire un fichier qu'il vient de modifier dans un turn ultérieur.

### 11.3 Plafond d'itérations

Ajouter la constante en haut de la classe `AgentLoop` :

```php
private const MAX_ITERATIONS = 30;
```

Le test `if (++$iteration > self::MAX_ITERATIONS)` est déjà câblé dans le snippet du 11.2.

**À dire à l'oral** :
- 30 = ordre de grandeur empirique. Claude Code est bien plus élevé (centaines) parce qu'il a des modèles plus longs à converger et des tâches plus complexes.
- C'est un **safety net**, pas une optimisation : en pratique avec gpt-5-mini sur des tâches normales on tape rarement plus de 10-15 itérations.

### 11.4 Vérifier l'effet

```bash
php bin/sfcode "Liste les fichiers PHP dans src/"
```

Avant : 10 appels à `glob` + 10 appels à `ls`. Après : un `glob("**/*.php")` unique, l'agent répond directement.

> ✅ Tag git : `step-11-harness-hardening`

### 11.5 Pour aller plus loin (à mentionner, pas à coder)

- **Compression de l'historique** : si on dépasse N tokens, résumer les outputs de tool les plus anciens avec un mini-LLM.
- **Pondération des tools** : injecter dans le system prompt des hints `Préfère X à Y quand Z`.
- **Tool dependencies** : déclarer que `read` sur un fichier rend `glob`/`ls` redondants sur ce même fichier.
- **Détection de patterns adversariaux** : si N appels identiques en moins de X secondes, on coupe.

---

## Chapitre 12 — Outro (5 min)

Points à couvrir à l'oral :

1. **Récap visuel** des briques codées (slide ou simple liste à l'écran).
2. **Ce qu'on n'a pas fait, exprès** :
   - **MCP** : 2 min de slide pour expliquer le concept et montrer le `mcp_servers.json` type. Pointer vers `symfony/mcp-bundle` et `symfony/ai-mate`.
   - **Subagents** : "Claude Code lance des sous-instances de lui-même avec leur propre contexte. Implémentable en 50 lignes par-dessus l'`AgentLoop`."
   - **Hooks** : "Garanties d'exécution avant/après chaque tool — utile pour formatage auto, audit, sécurité."
   - **Compaction avancée** : "Notre `/compact` est naïf. Anthropic décrit une compaction sélective qui préserve les artefacts."
   - **Memory inter-session** : "Mémoire persistante de l'utilisateur, indépendante de la session courante."
   - **Sandbox OS** : "Seatbelt sur macOS, Landlock+seccomp sur Linux, pour isoler `bash`."
3. **Repo** : `github.com/yoanbernabeu/sfcode`, tags `step-XX` par chapitre.
4. **Suite** : "Si la vidéo passe les X vues, je fais l'épisode 2 sur MCP." (call-to-action).
5. **Abonnement / réseaux**.

---

## Annexes

### A. `AGENTS.md` du repo `sfcode` (méta)

```markdown
# sfcode

Agent de code CLI à la Claude Code, écrit en PHP avec Symfony AI.

## Stack
- PHP 8.3, Symfony Console 7, Symfony AI Platform/Agent, Composer 2.

## Comment lancer
- `composer install`
- `cp .env.example .env.local && $EDITOR .env.local`  (clé OpenAI)
- `php bin/sfcode`

## Tools fournis
read, write, edit, bash, ls, glob.

## Conventions de code
- PSR-12, `declare(strict_types=1);` partout.
- Pas de framework full Symfony : DI manuel dans `src/Kernel.php`.
- Un tool = une classe `final` avec `__invoke()` et `#[AsTool]`.

## Points d'entrée
- `bin/sfcode` → `Sfcode\Command\ChatCommand`
- Cœur boucle : `Sfcode\Agent\AgentLoop::turn()`
```

### B. `.env.example`

```env
OPENAI_API_KEY=
SFCODE_MODEL=gpt-5-mini
```

### C. `README.md` minimal (pour le repo)

````markdown
# sfcode

Un agent de code CLI à la Claude Code, écrit en PHP avec Symfony AI.

Vidéo associée : [TODO lien YouTube].

## Quickstart

```bash
git clone https://github.com/yoanbernabeu/sfcode
cd sfcode
composer install
cp .env.example .env.local && $EDITOR .env.local
alias sfcode="$PWD/bin/sfcode"
sfcode
```

## Tags

Chaque tag `step-XX-*` correspond à un chapitre de la vidéo :

- `step-01-setup`
- `step-02-first-call`
- `step-03-agent-loop`
- `step-04-tools`
- `step-05-repl`
- `step-06-permissions`
- `step-07-prompt`
- `step-08-slash`
- `step-09-skills`
- `step-10-final-demo`

## Licence

MIT.
````

### D. `src/Session/SessionStore.php` (référence)

```php
<?php

declare(strict_types=1);

namespace Sfcode\Session;

use Sfcode\Agent\MessageHistory;
use Symfony\Component\Filesystem\Filesystem;

final class SessionStore
{
    public function __construct(private readonly string $dir)
    {
        (new Filesystem())->mkdir($this->dir);
    }

    public function save(MessageHistory $h, ?string $id = null): string
    {
        $id ??= date('Ymd-His');
        $file = $this->dir . '/' . $id . '.json';
        file_put_contents($file, json_encode($this->serialize($h), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        return $id;
    }

    public function resume(string|false|null $id): ?MessageHistory
    {
        if ($id === false || $id === null) return null;
        // false = pas d'option, null = option sans valeur (→ dernière session)
        $file = $id === ''
            ? $this->latest()
            : $this->dir . '/' . $id . '.json';
        if (!$file || !is_file($file)) return null;

        // À implémenter selon l'API MessageBag/Message de Symfony AI pour rehydrater
        // Stub minimal : retourne null pour repartir d'un historique frais
        return null;
    }

    private function latest(): ?string
    {
        $files = glob($this->dir . '/*.json') ?: [];
        if (!$files) return null;
        usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));
        return $files[0];
    }

    private function serialize(MessageHistory $h): array
    {
        // À adapter selon la sérialisation native de MessageBag
        return ['messages' => 'TODO_serialize_bag'];
    }
}
```

> ⚠️ La sérialisation/réhydratation des `Message` Symfony AI dépend de la version. Pour la vidéo, version minimale = on ne réhydrate pas et on annonce "feature partielle" — la persistance écrit le JSON, la reprise est laissée en exercice. C'est honnête, ça reste démontrable.

### E. Liste des fichiers du projet sfcode (récap)

```
bin/sfcode
composer.json
.env.example
.gitignore
AGENTS.md
README.md
prompts/system.txt
src/Kernel.php
src/Command/ChatCommand.php
src/Agent/AgentLoop.php
src/Agent/MessageHistory.php
src/Tool/ReadTool.php
src/Tool/WriteTool.php
src/Tool/EditTool.php
src/Tool/BashTool.php
src/Tool/LsTool.php
src/Tool/GlobTool.php
src/Tool/SkillTool.php
src/Permission/PermissionManager.php
src/Permission/PermissionMode.php
src/Slash/SlashRegistry.php
src/Skill/Skill.php
src/Skill/SkillLoader.php
src/Session/SessionStore.php
src/Prompt/SystemPromptBuilder.php
src/Console/Renderer.php
.sfcode/skills/php-commit/SKILL.md   (skill exemple commitée)
```

### F. Commandes utiles à avoir sous la main pendant le tournage

```bash
# Lancer en one-shot
php bin/sfcode "demande"

# REPL
php bin/sfcode

# Lister les sessions
ls -la .sfcode/sessions/

# Reset complet du projet de démo Symfony Demo
cd ~/Code/symfony-demo && git checkout . && git clean -fd

# Tag git d'un chapitre
git tag -a step-04-tools -m "Chapitre 4 — 6 tools"

# Push avec tags
git push origin main --tags

# Voir les diffs en cours
git diff
```

---

## Checklist J-1 avant tournage

- [ ] PHP 8.3 OK (`php -v`)
- [ ] Clé OpenAI valide, budget > 5 $
- [ ] `gpt-5-mini` répond (test : `curl … /v1/chat/completions`)
- [ ] Symfony Demo cloné, `composer install` fait, app lancée
- [ ] Repo `sfcode` créé sur GitHub, vide, MIT
- [ ] OBS/screen recording configuré (résolution, mic, niveau audio)
- [ ] Terminal en grosse police (16+), thème sombre, agrandi
- [ ] Notes papier à portée de main : scénario de démo + chapitres
- [ ] Mode "Ne pas déranger" activé (notifs OFF)
- [ ] Boisson et eau prêtes (2h c'est long)
- [ ] Caféine raisonnable

Bonne vidéo. 🎬
