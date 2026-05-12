# Changelog

All notable changes to this project are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and the project adheres to [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- Quality tooling: `phpstan` level 8, `php-cs-fixer` with `@Symfony` +
  `@Symfony:risky` rulesets, Composer scripts `cs`/`cs-fix`/`phpstan`/`qa`.
- Project exceptions under `Sfcode\Exception\` (marker interface
  `ExceptionInterface`, plus `RuntimeException`, `InvalidArgumentException`,
  `MissingApiKeyException`, `UnknownProviderException`).
- `CONTRIBUTING.md`, `CHANGELOG.md`.

### Changed

- `AgentLoop::turn()` and `AgentLoop::turnStream()` factored through the
  private `executeToolCalls()` and `failOnMaxIterations()` helpers (roughly
  80 lines of duplication eliminated).
- `ChatCommand::execute()`: turn choreography extracted into
  `Sfcode\Tui\TurnRunner` (down from ~250 lines to ~95).
- `PermissionManager`: dropped the legacy `Renderer` dependency; without an
  injected `PermissionRequester`, `ask` tools are now denied for safety
  (instead of the previous `fgets(STDIN)` fallback).
- Full project translation to English (code, comments, PHPDoc, user-facing
  strings, system prompt, documentation). The assistant's reply language still
  follows the user's prompt language.

### Removed

- `Sfcode\Tui\Widget\HelloWidget` (orphaned after the removal of
  `HelloTuiCommand`).
