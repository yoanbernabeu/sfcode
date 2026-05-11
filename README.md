# sfcode — SymfonyCode

> Un agent de code CLI à la Claude Code, écrit en PHP avec Symfony AI.

Projet de support pour la vidéo YouTube **« On construit un agent de code en Symfony »** (Yoan Bernabeu, 2026).

```
            __                _
  ___ / _| ___ ___   __| | ___
 / __| |_ / __/ _ \ / _` |/ _ \
 \__ \  _| (_| (_) | (_| |  __/
 |___/_|  \___\___/ \__,_|\___|
```

## Fonctionnalités

- 🔁 **Boucle agentique** propre, codée à la main, sans framework qui masque la magie
- 🛠️ **6 tools natifs** : `read`, `write`, `edit`, `bash`, `ls`, `glob`
- 🔐 **Permissions à 3 étages** : règle par tool, mode global, confirmation utilisateur
- 💬 **REPL interactif** avec slash commands (`/help`, `/clear`, `/auto`, `/cost`, `/init`, `/compact`, `/skills`…)
- 📚 **Skills compatibles Claude Code** : déposez vos `SKILL.md` dans `.sfcode/skills/`, ça marche
- 🧠 **System prompt dynamique** : injecte CWD, OS, tools, skills, `AGENTS.md` du projet
- 💾 **Persistance auto** des sessions dans `.sfcode/sessions/`
- 🔌 **Multi-provider** via `symfony/ai-platform` (démo OpenAI, fallback Ollama documenté)

## Quickstart

```bash
git clone https://github.com/yoanbernabeu/sfcode
cd sfcode
composer install
cp .env.example .env.local && $EDITOR .env.local   # coller la clé OPENAI_API_KEY
alias sfcode="$PWD/bin/sfcode"
sfcode
```

## Prérequis

- PHP 8.3+
- Composer 2.x
- ext-curl, ext-mbstring, ext-json
- Linux / macOS / WSL2
- Une clé API OpenAI (~5 $ suffisent largement)

## Architecture

```
bin/sfcode                 # entrypoint
src/
├── Kernel.php             # DI manuel léger
├── Command/ChatCommand    # commande Console (REPL + one-shot)
├── Agent/
│   ├── AgentLoop          # LA boucle agentique
│   └── MessageHistory     # wrapper sur MessageBag Symfony AI
├── Tool/                  # 6 tools natifs + SkillTool
├── Permission/            # 3 modes globaux + règles par tool
├── Slash/SlashRegistry    # 10 méta-commandes /xxx
├── Skill/                 # loader cascade project > user
├── Prompt/SystemPromptBuilder  # composition à chaud
├── Session/SessionStore   # persistance JSON par session
└── Console/Renderer       # banner, couleurs, streaming
prompts/system.txt         # template du system prompt
.sfcode/skills/            # skills (commitées)
```

## Tags par chapitre de la vidéo

Chaque tag `step-XX-...` correspond à un chapitre du tournage — utile pour
suivre la construction étape par étape :

| Tag                          | Chapitre                                |
| ---------------------------- | --------------------------------------- |
| `step-00-init`               | 0 — Init du repo                        |
| `step-01-setup`              | 1 — Setup projet                        |
| `step-02-first-call`         | 2 — Premier appel LLM (one-shot)        |
| `step-03-agent-loop`         | 3 — La boucle agentique                 |
| `step-04-tools`              | 4 — Les 6 tools natifs                  |
| `step-05-repl`               | 5 — REPL + streaming                    |
| `step-06-permissions`        | 6 — Permissions à 3 étages              |
| `step-07-prompt`             | 7 — System prompt dynamique + AGENTS.md |
| `step-08-slash`              | 8 — Slash commands                      |
| `step-09-skills`             | 9 — Skills                              |
| `step-10-final-demo`         | 10 — Sessions + README final            |

Pour rejouer un chapitre :

```bash
git checkout step-04-tools
```

## Hors scope (volontairement)

MCP, subagents, hooks, sandbox OS, compaction avancée, memory inter-session.
Évoqués en outro de la vidéo, à reprendre dans un épisode 2.

## Licence

[MIT](./LICENSE).
