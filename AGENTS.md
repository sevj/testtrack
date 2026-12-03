# Testtrack

Plays the APIs an application calls, in development and in tests, and remembers what it is sent. Part of the Switchyard
suite's tools. Design: `docs/design/testtrack.md` in the switchyard repository; read it before changing behaviour.

It is a development tool: projects install it with `require-dev`, and it must never be reachable from outside. The
package knows no real partner: definitions belong to the projects, and `tests/Api/` only has made-up ones.

## Git

- One change per branch (`feature/<name>`, `fix/<name>`, `chore/<name>`), merged with `--no-ff`. Never commit on `main`.
- Ask before merging into `main`, pushing it, or tagging.
- Commits in English, imperative, one concern each. A visible change adds a line to `CHANGELOG.md`.

## Running things

PHP is not installed on the host: everything runs in Docker.

```
docker compose run --rm php composer install
docker compose run --rm php composer qa        # cs, stan, test
docker compose run --rm php composer cs-fix
```

Read the exit code of the command itself, never through a pipe.

## Architecture

| Where | Role |
| --- | --- |
| `Testtrack`, `Api`, `ApiDefinition`, `ApiFormat` | What a project writes: its APIs, their resources, routes, errors |
| `Engine`, `Auth`, `Fault` | Answering a call |
| `Storage` | One SQLite file per API: records, history, calls, snapshots |
| `Screens`, `templates`, `public` | The screens under `/_testtrack`, drawn with switchyard-ui |
| `Command` | `vendor/bin/testtrack` |
| `Testing` | The same engine inside a PHPUnit test, on a database in memory |
| `Bridge` | Optional: the screens as a product of the suite's back office |
| `Verify` | The same calls on the simulated API and on the real one |

- Every visible text of the screens is in `translations/`, in English and in French.
- A call that is not covered answers 501 and says so: never guess an answer.
- Credentials and tokens are never written to the call log.
- `verify` compares shapes, never values: its report must be safe to share.

## Code style and tests

PHP 8.4, `final` and `readonly` wherever possible, php-cs-fixer with `@Symfony`, PHPStan at level max. Comments say why,
never what. Unit tests for code that carries logic; functional tests go through the real server.
