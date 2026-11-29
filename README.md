# Agent Session (`voku/agent-session`)

[![Build Status](https://github.com/voku/agent-session/actions/workflows/ci.yml/badge.svg)](https://github.com/voku/agent-session/actions)
[![Latest Stable Version](https://poser.pugx.org/voku/agent-session/v/stable)](https://packagist.org/packages/voku/agent-session)
[![Total Downloads](https://poser.pugx.org/voku/agent-session/downloads)](https://packagist.org/packages/voku/agent-session)
[![Monthly Downloads](https://poser.pugx.org/voku/agent-session/d/monthly)](https://packagist.org/packages/voku/agent-session)
[![License](https://poser.pugx.org/voku/agent-session/license)](https://packagist.org/packages/voku/agent-session)
[![PHP Version Require](https://poser.pugx.org/voku/agent-session/require/php)](https://packagist.org/packages/voku/agent-session)
[![GitHub Stars](https://img.shields.io/github/stars/voku/agent-session?style=flat-square)](https://github.com/voku/agent-session/stargazers)
[![GitHub Forks](https://img.shields.io/github/forks/voku/agent-session?style=flat-square)](https://github.com/voku/agent-session/network/members)

**Pruneable, per-task working memory for coding agents: plan, assumptions, decisions, validation runs and resumable checkpoints, as plain files with a PHP API and a CLI.**

A *task* is durable intent. A *session* is the temporary context an agent needs
to finish it. That context should help the current task and then be pruned; it
is **not** project memory and must not quietly become durable architecture.
This package keeps that layer explicit, claimable and bounded.

Part of the [Agent Loop](https://github.com/voku/agent-loop) toolchain: owns per-task working memory; consumed by `voku/agent-loop`.

## Contents

- [Install](#install)
- [Quickstart](#quickstart)
- [What a session holds](#what-a-session-holds)
- [CLI commands](#cli-commands)
- [Boundaries](#boundaries)
- [Documentation](#documentation)
- [Part of the Agent Loop toolchain](#part-of-the-agent-loop-toolchain)
- [Development](#development)

## Install

```bash
composer require voku/agent-session
```

Requires PHP 8.3+. No runtime dependencies.

## Quickstart

### CLI

Sessions are stored under `<cwd>/.agent-loop/sessions` by default; pass
`--root PATH` to use another directory. A Session id is `<date>-<slug>` (with a
numeric suffix on collision); the slug comes from `--slug` or, without it,
from the task id.

```bash
# start working memory for a task (--by also claims it)
vendor/bin/agent-session start --task task.002.remove-session-access --slug remove-session-access --by lars --base-commit abc123
ID=2026-11-29-remove-session-access   # the id printed by "start"

# record what the agent decided, checkpointed and verified
vendor/bin/agent-session record "$ID" --kind decision --title "Keep change module-scoped" --body "..."
vendor/bin/agent-session checkpoint "$ID" --title "Implementation" --body "Updated the primary service."
vendor/bin/agent-session validation record "$ID" --contract-revision 1 --command "composer ci" --status passed --exit-code 0

# hand the task to a fresh agent, then retire the working memory
vendor/bin/agent-session handoff "$ID"
vendor/bin/agent-session close "$ID" --status done
vendor/bin/agent-session prune --keep-days 30 --status done,dropped --dry-run
```

`start` prints the new id and path:

```text
Started session: 2026-11-29-remove-session-access
- path: /path/to/project/.agent-loop/sessions/2026-11-29-remove-session-access
- working-memory files: plan.md, assumptions.md, decisions.md, validation.md, checkpoints/
```

`handoff` prints a bounded resume packet (Markdown by default, `--format json`
for machines); an excerpt:

```text
# Session handoff: 2026-11-29-remove-session-access

- Task: task.002.remove-session-access
- Status: active
- Claimed by: lars
- Base commit: abc123
...
## Latest checkpoint

Updated the primary service.

## Decisions

- Keep change module-scoped
```

### PHP

Hosts should embed the typed API rather than shell out:

```php
use voku\AgentSession\SessionStatus;
use voku\AgentSession\SessionStore;

$sessions = new SessionStore();

$session = $sessions->create($sessionsRoot, 'task.042', by: 'codex', baseCommit: 'abc123');
$sessions->appendRecord($session, 'decision', 'Keep change module-scoped', 'Only touch src/Foo.');
$session = $sessions->addCheckpoint($session, 'Discovery', 'Located the primary service.');

$active = $sessions->activeForTask($sessionsRoot, 'task.042'); // exactly one open Session, or null
$sessions->close($active, SessionStatus::DONE);
```

`create()` refuses a second open governed Session for the same task, and
`activeForTask()` throws `AmbiguousActiveSession` instead of guessing when it
finds more than one. See [docs/php-api.md](docs/php-api.md) for the full host
integration contract (allocation rules, handoff projection, validation-evidence
selection, embedding the CLI).

## What a session holds

Each session is one directory under the sessions root:

```text
.agent-loop/
  sessions/
    2026-06-07-remove-session-access/
      session.json               # metadata: task id, status, claim, base commit, checkpoints
      plan.md
      assumptions.md
      decisions.md
      validation.md
      validation-evidence.jsonl  # append-only validation executions (created on first record)
      checkpoints/
        index.md
        001-discovery.md
```

| Part | Purpose |
| --- | --- |
| `session.json` | Claim metadata that makes parallel agents safe: `claimed_by`, `claimed_at`, `base_commit` |
| `plan.md`, `assumptions.md`, `decisions.md` | What the agent intends, assumed and decided |
| `validation-evidence.jsonl` | Executions recorded against the Contract revision that required them; a record cannot claim `passed` with a non-zero exit code |
| `checkpoints/` | Numbered, resumable progress notes |

## CLI commands

| Command | Purpose |
| --- | --- |
| `start --task ID [--by ACTOR] [--base-commit SHA] [--slug S] [--ephemeral]` | Start a session |
| `claim <id> --by ACTOR [--base-commit SHA] [--force]` | Claim a session; refuses a live claim by someone else unless `--force` |
| `record <id> --kind decision\|assumption --title T [--body TEXT]` | Add a decision or assumption |
| `checkpoint <id> --title T [--body TEXT]` | Add a checkpoint |
| `validation record <id> --contract-revision N --command C --status passed\|failed --exit-code N` | Record a run-local validation observation |
| `list [--status STATUS] [--task ID]`, `show <id>` | Inspect sessions |
| `handoff <id> [--format md\|json]` | Resume packet for a fresh agent |
| `close <id> --status done\|dropped [--reason TEXT]`, `reopen <id> --reason TEXT` | Close or reopen (only a Session closed as done) |
| `prune [--keep-days N] [--status done,dropped] [--dry-run]` | Retention cleanup |

Run `vendor/bin/agent-session --help` or see [docs/cli.md](docs/cli.md) for
every option.

## Boundaries

- A Session is working memory, not proof: do not use a historical PASS recorded
  in a Session as evidence of current source correctness.
- Contract revisions, approval and governed transitions are owned by
  `voku/agent-loop`. In a governed workflow, enter through
  `agent-loop enter <task-id>` and close out through `agent-loop finish <task-id>`;
  the standalone CLI exposes only working-memory operations and validation
  observations.
- Durable Learning close-out is owned by `voku/agent-learning`; findings are
  distilled *from* a finished session, not stored in it.
- Durable tasks are owned by `voku/agent-kanban`; Recall and prompt construction
  by `voku/agent-recall-compiler`.

Keeping those artifacts out of the Session is what makes pruning safe.

## Documentation

| Document | Covers |
| --- | --- |
| [docs/cli.md](docs/cli.md) | CLI reference and the relationship to the governed `agent-loop` lifecycle |
| [docs/php-api.md](docs/php-api.md) | Typed host integration, Session allocation rules, handoff, validation evidence |
| [UPGRADING.md](UPGRADING.md) | Breaking changes between releases, including the `session_plan/` to `.agent-loop/sessions/` move |
| [CHANGELOG.md](CHANGELOG.md) | Release history |
| [AGENTS.md](AGENTS.md) | Repository role, dependency direction, invariants |

## Part of the Agent Loop toolchain

Each package owns one concern and can be used on its own. [`voku/agent-loop`](https://github.com/voku/agent-loop) composes them into one governed workflow.

| Package | Owns |
| --- | --- |
| [agent-loop](https://github.com/voku/agent-loop) | Task Contracts, lifecycle, next actions, validation and review gates |
| [agent-kanban](https://github.com/voku/agent-kanban) | Git-native Markdown board and card semantics |
| **[agent-session](https://github.com/voku/agent-session)** | Per-task working memory, decisions and checkpoints |
| [agent-map](https://github.com/voku/agent-map) | Read-only repository symbol maps and typed edit plans |
| [agent-edit](https://github.com/voku/agent-edit) | Transactional, verified application of edit plans |
| [agent-graph](https://github.com/voku/agent-graph) | Deterministic SQLite graph index and runtime |
| [agent-recall-compiler](https://github.com/voku/agent-recall-compiler) | Bounded task context (Recall) and prompt recipes |
| [agent-learning](https://github.com/voku/agent-learning) | Reviewable findings, proposals and durable guidance |
| [agent-skills](https://github.com/voku/agent-skills) | Portable engineering skills for coding agents |
| [agent-ui](https://github.com/voku/agent-ui) | Local server-rendered control plane for humans |
| [agent-decision](https://github.com/voku/agent-decision) | Experimental bounded, advisory-only decision helper |
| [agent-dotfiles](https://github.com/voku/agent-dotfiles) | Shell dotfiles for non-interactive agent shells |

## Development

```bash
composer install
composer ci   # validate --strict + phpunit + phpstan
```

Where to make repository changes:

| Concern | Source of truth |
| --- | --- |
| Session identity, state and persistence | [`src/Session.php`](src/Session.php), [`src/SessionStatus.php`](src/SessionStatus.php) and [`src/SessionStore.php`](src/SessionStore.php) |
| Recorded validation observations | [`src/ValidationEvidence.php`](src/ValidationEvidence.php) and [`src/ValidationEvidenceStore.php`](src/ValidationEvidenceStore.php) |
| Bounded handoff to another agent | [`src/SessionHandoffProjector.php`](src/SessionHandoffProjector.php) and [`src/SessionHandoff.php`](src/SessionHandoff.php) |
| Integration and CLI contracts | [PHP API](docs/php-api.md), [CLI reference](docs/cli.md) and [`src/Cli.php`](src/Cli.php) |
| Regression tests | [`tests/`](tests/) |

The package ships a maintainer skill for agents working on the package itself,
at `resources/skills/agent-session-maintainer/SKILL.md`. Resolve shipped assets
through `PackageResources` instead of hard-coding paths:

```php
use voku\AgentSession\PackageResources;

PackageResources::SKILLS;       // 'resources/skills'
PackageResources::skillsRoot(); // absolute path inside the installed package
```

See [CONTRIBUTING.md](CONTRIBUTING.md) before opening a pull request.

## License

MIT — see [LICENSE](LICENSE).
