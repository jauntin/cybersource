# CyberSource

Laravel package wrap CyberSource REST API: card payments, refunds, Microform v2 sessions. Consumer app `gatherguard/backend` install from GitHub VCS.

## Request flow

`*Service` → `Internal/*RequestAdapter` → `Internal/RequestHeaders` (HMAC HTTP signature) → Laravel `Http` → `Internal/*ResponseAdapter`.

Services catch every `Throwable` and return `ErrorResponse`. Callers branch on return type, not on exceptions.

Public API = `src/Api/*` (not `Internal/`), `Rules/ValidTokenRule`, and `testing/MocksPaymentServices` trait. Trait ship in prod autoload: consumer app tests use it. `testDecline` / `testInvalidData` flags build bad requests on purpose, so CyberSource sandbox return decline or error.

## Commands

Run inside app container at `/workspace/cybersource`:

- `vendor/bin/phpunit`
- `vendor/bin/pint --test`
- `vendor/bin/phpstan` (level 8 on `src`, Larastan)

`composer.lock` and `vendor/` gitignored. "Composer detected issues in your platform" error = `vendor/` built on different PHP. Run `composer update` in container.

## Tests and CI

Tests never hit real CyberSource. `TestCase` call `Http::preventStrayRequests()`; fake responses with `Http::fake`.

Snapshots (`spatie/phpunit-snapshot-assertions`, `__snapshots__/*.yml`) are golden baseline for request bodies, signed headers, mapped responses. Changed snapshot = changed wire format. Regenerate with `vendor/bin/phpunit -d --update-snapshots` only when change is intended, and review diff.

CI run PHPUnit with both `--prefer-lowest` and `--prefer-stable`. Code must work on lowest versions `composer.json` allow. On PRs, CI run Pint, push fix commit — pull before push again.
