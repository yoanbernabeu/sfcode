# Contributing to sfcode

Thanks for your interest in the project. Here are the conventions to follow
when proposing a contribution.

## Requirements

- **PHP 8.4.1+** (the project uses recent features: `readonly` classes,
  typed `const`, inline `new` expressions)
- **Composer 2**
- A Unix-like environment (Linux, macOS, WSL2) — native Windows is not
  supported due to `stty` / `pcntl` dependencies
- An OpenAI API key or a local Ollama install to actually run the agent

## Local setup

```bash
git clone https://github.com/yoanbernabeu/sfcode.git
cd sfcode
composer install
cp .env.example .env.local
# Edit .env.local to add OPENAI_API_KEY
php bin/sfcode
```

## Code style

The project follows Symfony OSS conventions.

### Rules

- **PSR-12** + `@Symfony` + `@Symfony:risky` rulesets (Yoda comparisons,
  qualified namespaces, etc.)
- `declare(strict_types=1);` is mandatory in every PHP file
- Classes are `final` by default (unless they are interfaces, abstract base
  classes, or explicitly designed for extension)
- `readonly` properties + constructor property promotion wherever possible
- **All code, comments and user-facing strings are in English**. The
  assistant's reply language follows the user's prompt language.

### Tooling

```bash
composer cs          # check style (dry-run)
composer cs-fix      # apply style fixes
composer phpstan     # static analysis level 8
composer qa          # everything
```

Every PR must pass `composer qa` cleanly.

### Exceptions

Always use the project exceptions under `Sfcode\Exception\`:

- `Sfcode\Exception\RuntimeException` for runtime failures
- `Sfcode\Exception\InvalidArgumentException` for API contract violations
- More specific subclasses for well-known cases (`MissingApiKeyException`,
  `UnknownProviderException`)

Do not throw native `\RuntimeException` or `\InvalidArgumentException`
directly — go through one of the project subclasses so that callers can
write `catch (Sfcode\Exception\ExceptionInterface $e)`.

## Architecture

Main components:

```
src/
├── Agent/        Agentic loop (AgentLoop, MessageHistory)
├── Command/      Symfony Console commands (chat)
├── Exception/    Project exceptions
├── Permission/   Authorization handling (mode + per-tool rules)
├── Platform/     Symfony AI factory (OpenAI / Ollama)
├── Prompt/       System prompt composition
├── Session/      Session persistence
├── Skill/        Skills (Claude Code compatible, project > user cascade)
├── Tool/         Built-in tools (read, write, edit, bash, ls, glob, skill)
├── Tui/          UI layer (widgets, slash handler, turn runner)
└── Kernel.php    Symfony 8.1 standard DI kernel
```

See `AGENTS.md` for an agent-oriented description of the project.

## Contribution workflow

1. **Open an issue first** for any non-trivial change or new feature.
2. **Dedicated branch**: `git checkout -b feature/my-feature` from `main`.
3. **Commit messages**: [Emoji-Log](https://github.com/dannyfritz/commit-message-emoji)
   style:
   - 📦 `NEW` — new feature
   - 👌 `IMPROVE` — improvement of an existing feature
   - 🐛 `FIX` — bug fix
   - 🔧 `CHORE` — maintenance, refactor with no functional change
   - 📚 `DOC` — documentation
4. **Pull request**: `composer qa` must pass, with a clear description in
   English.

## Known limitations

- No unit tests yet — top priority on the roadmap (`phpunit/phpunit` is already
  installed as a dev dependency).
- The streaming OpenAI Responses API does not yield text chunks while the LLM
  is producing tool calls (it sends them only at `response.completed`). Live
  tool-call visibility is preserved through the activity bar in the UI.

## License

Every contribution is released under the [MIT License](./LICENSE).
