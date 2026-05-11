# sfcode

Agent de code CLI à la Claude Code, écrit en PHP avec Symfony AI.
Projet de support pour la vidéo « On construit un agent de code en Symfony ».

## Stack

- PHP 8.3, ext-curl / mbstring / json
- Symfony Console 7
- Symfony AI Platform + Agent (Toolbox, `#[AsTool]`)
- Composer 2.x
- Aucune dépendance à `symfony/framework-bundle` : DI manuel dans `src/Kernel.php`.

## Lancer le projet

```bash
composer install
cp .env.example .env.local && $EDITOR .env.local   # coller la clé OPENAI_API_KEY
php bin/sfcode                                     # REPL
php bin/sfcode "ta question"                       # one-shot
```

## Conventions de code

- PSR-12, `declare(strict_types=1);` partout.
- Pas de framework full Symfony : DI manuel léger.
- Un tool = une classe `final` avec `__invoke()` et `#[AsTool('name', 'description')]`.
- Pas de commentaire d'évidence — seulement les *pourquoi* non-triviaux.
- Réponses agent en français, concises, ton direct.

## Points d'entrée

- `bin/sfcode` → `Sfcode\Command\ChatCommand`
- Cœur boucle : `Sfcode\Agent\AgentLoop::turn()`
- Tools : `src/Tool/*.php` (un fichier = un tool)
- Permissions : `src/Permission/PermissionManager.php`
- Skills : `src/Skill/SkillLoader.php` (cascade project > user, format compat Claude Code)

## Hors scope (volontaire)

MCP, subagents, hooks, sandbox OS, compaction avancée, memory inter-session.
Évoqués en outro, à reprendre dans une vidéo 2.
