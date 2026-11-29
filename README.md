# Agent Session (`voku/agent-session`)

[![Build Status](https://github.com/voku/agent-session/actions/workflows/ci.yml/badge.svg)](https://github.com/voku/agent-session/actions)
[![Latest Stable Version](https://poser.pugx.org/voku/agent-session/v/stable)](https://packagist.org/packages/voku/agent-session)
[![Total Downloads](https://poser.pugx.org/voku/agent-session/downloads)](https://packagist.org/packages/voku/agent-session)
[![Monthly Downloads](https://poser.pugx.org/voku/agent-session/d/monthly)](https://packagist.org/packages/voku/agent-session)
[![License](https://poser.pugx.org/voku/agent-session/license)](https://packagist.org/packages/voku/agent-session)
[![PHP Version Require](https://poser.pugx.org/voku/agent-session/require/php)](https://packagist.org/packages/voku/agent-session)
[![GitHub Stars](https://img.shields.io/github/stars/voku/agent-session?style=flat-square)](https://github.com/voku/agent-session/stargazers)
[![GitHub Forks](https://img.shields.io/github/forks/voku/agent-session?style=flat-square)](https://github.com/voku/agent-session/network/members)

**When the agent's context resets, the task should not: per-task working memory (plan, assumptions, decisions, validation runs, checkpoints) as plain files that a fresh agent resumes from, and that you can prune once the task is done.**

You get:

- **One owner per task.** `start --by` claims the Session at once; `claim` refuses another actor's live claim unless you pass `--force` (checked before the locked write, so two claims racing on an unclaimed Session are not refused); a second open governed Session for the same task is refused, and `activeForTask()` throws `AmbiguousActiveSession` instead of guessing. Ephemeral Sessions are outside this rule in both directions.
- **Validation evidence that cannot lie about its exit code.** Runs are appended to `validation-evidence.jsonl`, bound to the Contract revision that required them; a record with `--status passed` and a non-zero `--exit-code` is rejected.
- **A resume packet, not a transcript.** `handoff` prints a bounded Markdown or JSON packet: task, claim, base commit, latest checkpoint, decisions. No runtime dependencies beyond PHP 8.3+.

> Part of [Agent Loop](https://github.com/voku/agent-loop) — a deterministic, local-first workflow for coding agents: approved Contracts, explicit next actions, evidence before "done". This package owns per-task working memory.

## Quickstart

```bash
composer require voku/agent-session
```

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

From PHP, embed `SessionStore` instead of shelling out; see [docs/php-api.md](docs/php-api.md).

## Why pruneable?

A *task* is durable intent. A *session* is the temporary context an agent needs to finish it.
That context helps the current task and is then pruned; it is **not** project memory, and a
historical PASS recorded in a Session is not evidence that the current source is correct. Contract
approval belongs to `voku/agent-loop`, durable findings to `voku/agent-learning`
([boundaries](docs/boundaries.md)).

## Documentation

| I want to… | Read |
| --- | --- |
| Understand Sessions and what a Session directory holds | [docs/concepts.md](docs/concepts.md) |
| Look up a CLI command or option | [docs/cli.md](docs/cli.md) |
| Embed Sessions in a PHP host (allocation, handoff, evidence selection) | [docs/php-api.md](docs/php-api.md) |
| Know what a Session must not be used for | [docs/boundaries.md](docs/boundaries.md) |
| Upgrade from `session_plan/` or an older release | [UPGRADING.md](UPGRADING.md) |
| See what changed | [CHANGELOG.md](CHANGELOG.md) |
| Change this package, or point an agent at it | [docs/development.md](docs/development.md), [CONTRIBUTING.md](CONTRIBUTING.md), [AGENTS.md](AGENTS.md) |
| Browse every page | [docs/README.md](docs/README.md) |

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

Where each concern lives, and the shipped maintainer skill: [docs/development.md](docs/development.md).
See [CONTRIBUTING.md](CONTRIBUTING.md) before opening a pull request.

## License

MIT — see [LICENSE](LICENSE).
