# Changelog

All notable changes to this project are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 0.7.11 - 2027-01-02

### Added

- `ValidationEvidenceStore::record()` takes `headCommit`, the commit that was
  checked out when the command was observed. The record keeps it as
  `head_commit`, so a caller can tell whether a later commit changed something
  the command may read. Records without it stay valid and unchanged.

## 0.7.10 - 2027-01-02

### Fixed

- The handoff keeps letters such as "Å" and "х" whole. It cut them in two, and the text was no valid UTF-8 any more.

## 0.7.9 - 2027-01-02

### Added

- `agent-session --version` prints the installed version.

### Fixed

- `agent-session` without a command, also with only `--root`, prints the help.
  Before, it said `Unknown command: --root`.

## 0.7.8 - 2026-12-30

### Added

- `list --format json` prints the Sessions as JSON (`type` `session-list`), with
  the unreadable and unsupported ones in lists of their own. `--format` was
  ignored before.

### Fixed

- `<command> --help` prints the help. Before, `list --help` and
  `show <id> --help` ran the command.

### Changed

- Every command refuses an option it does not know, and `list` refuses an
  unknown `--status`. Both were ignored before, so a typo such as
  `--stauts active` listed every Session.

## 0.7.7 - 2026-12-23

### Fixed

- Two actors that claim the same unclaimed Session at the same moment no longer
  both succeed. The owner is now checked under the store lock, so the second one
  is refused. `SessionStore::claim()` refuses a live claim by someone else too;
  pass `force: true` to take it over, as `claim --force` does.

## 0.7.6 - 2026-12-18

### Changed

- The Composer dist archive no longer ships development-only files:
  `.claude/`, `.release/`, `AGENTS.md`, `CODE_OF_CONDUCT.md`,
  `CONTRIBUTING.md`, `SECURITY.md`, `docs/` and `renovate.json` are marked
  `export-ignore`. The documentation stays in the repository on GitHub;
  `bin/agent-session`, `src/`, `resources/` (the skill files
  `PackageResources` points at), `README.md`, `CHANGELOG.md`, `UPGRADING.md`
  and `LICENSE` still ship.

## 0.7.5 - 2026-12-14

### Added

- `SessionStore::listing()` returns a `SessionListing` that sorts every Session
  directory under a root (a real directory that holds a regular `session.json`)
  into `sessions` (readable), `unreadable` (`UnreadableSessionEntry`) and
  `unsupported` (`UnsupportedSessionVersionEntry`: id, path, metadata path,
  declared version).
  It does not throw for metadata content, so a report can still render a store
  that holds a Session of an unsupported schema version. Before, `readable()`
  threw for such a store and `unreadable()` did not list the Session, so one
  Session hid all the others (voku/agent-loop#1689). Task selection must not be
  rebuilt on it: `load()`, `all()`, `readable()`, `allForTask()`,
  `openForTask()`, `activeForTask()`, governed allocation and `prune()` still
  fail closed with `UnsupportedSessionMetadataVersion`.
- `UnsupportedSessionMetadataVersion` carries `metadataPath` and
  `declaredVersion` as typed properties. Its message is unchanged.

### Changed

- `agent-session list` (without `--task`) prints a Session that declares an
  unsupported schema version as an `unsupported` row with its `schema_version`,
  instead of failing the whole listing. `agent-session list --task` and
  `agent-session prune` still fail for such a store.

### Fixed

- `bin/agent-session` is committed as executable (mode 100755), like the other agent-* binaries. Before, it was 100644, so running `bin/agent-session` directly from a checkout failed with "Permission denied". The `vendor/bin` proxy Composer generates was not affected.

## 0.7.4 - 2026-11-29

### Added

- `SessionStore::readable()` lists the Sessions whose metadata can be read and
  `SessionStore::unreadable()` lists every Session directory whose
  `session.json` cannot be read or decoded, as `UnreadableSessionEntry` values
  (id, path, metadata path, reason). Neither fails on an unreadable entry, so
  reporting and housekeeping can render a store that contains one.
- `UnreadableSessionMetadata`, a `RuntimeException` subclass carrying the
  unreadable entries and, for a task-scoped lookup, the task id. Hosts can route
  a repair or removal from `sessionIds()` / `paths()` / `metadataPaths()`
  instead of parsing the message.

### Changed

- Unreadable Session metadata now fails with `UnreadableSessionMetadata`
  instead of a plain `RuntimeException`, from `load()`, `all()`,
  `allForTask()`, `openForTask()`, `activeForTask()` and governed allocation.
  `all()` and the task-scoped lookups name every unreadable Session under the
  root instead of the first one. They still fail closed for every task: the
  task is recorded only in the unreadable file, and neither `create()` (caller
  slug) nor `rehydrate()` (caller id) ties the id to a task, so no entry can be
  proved to belong to another task.
- An unsupported metadata schema version keeps failing closed with
  `UnsupportedSessionMetadataVersion` and is not reported as unreadable.
- `agent-session list` (without `--task`) reports unreadable Sessions instead of
  failing, and `agent-session prune` names the unreadable Sessions it skipped.

### Fixed

- `SessionStore::prune()` no longer aborts on an unreadable Session; it keeps
  that Session and removes the eligible readable ones.

## 0.7.3 - 2026-11-29

### Fixed

- `validation.md` no longer labels a recorded validation's timestamp "Executed". The time is when the observation was recorded, and a caller may record a pass it did not run itself: agent-loop's `finish` records a pass it reused from the pipeline, with `recorded_by` `agent-loop.finish.reused` and a "reused, not executed" note, which the summary then showed as an execution at that moment. The line now reads `- Recorded:`, and a `- Recorded by:` line names the recorder when one is given. The JSON record, including its `executed_at` field, and the PHP API are unchanged (voku/agent-loop#1135).

## 0.7.2 - 2026-10-24

### Security

- Reject reads through symlinked session directories and metadata, and make pruning unlink symlink entries without traversing their targets.

## 0.7.1 - 2026-09-13

### Added

- Add typed consumer and maintainer resource scoping to `PackageResources`: `consumerSkills()` returns an empty array, and `maintainerSkills()` explicitly classifies `agent-session-maintainer` as an owner repository skill.


### Added

- `PackageResources` is the single owner of package-shipped resource locations,
  matching `agent-loop`, `agent-map`, `agent-learning`, and
  `agent-recall-compiler`. Hosts that projected assets by spelling
  `vendor/voku/agent-session/...` themselves can ask for `SKILLS` /
  `skillsRoot()` instead, so a future layout change stays a fact of this package.
- `resources/skills/agent-session-maintainer/SKILL.md` ships the maintainer
  guidance for agents changing this package: dependency direction, the
  invariants a change has to preserve, and the declared validation gate.
- `docs/` now holds the CLI reference (`docs/cli.md`) and the typed host
  integration contract (`docs/php-api.md`), indexed by `docs/README.md`. The
  README keeps the overview, requirements, install, and a quick start.
- `UPGRADING.md` records breaking changes, starting with the
  `session_plan/` -> `.agent-loop/sessions/` sessions-root move that was
  previously documented only inside the README.
- A `Makefile` exposes the same `install` / `test` / `phpstan` / `ci` entry
  points the sibling packages use.
- CI gained an `installed-consumer` job that installs the package into a clean
  Composer consumer and a `dist-hygiene` job that checks the released
  `git archive` ships `resources/skills` while excluding tests, `phpunit.xml`,
  `phpstan.neon.dist`, and the `Makefile`. A Composer path repository copies the
  directory verbatim, so export-ignore can only be verified against a real
  archive.

### Changed

- `.gitattributes` marks development-only surfaces `export-ignore`, so released
  archives no longer ship `.github/`, `tests/`, `phpunit.xml`,
  `phpstan.neon.dist`, or the `Makefile`.

## 0.6.4 - 2026-08-29

### Fixed

- `SessionStore::load()` now enforces the `session.json` schema boundary that
  Session metadata already publishes. Schema `1.0` and `1.1` are read
  explicitly; missing, malformed, future, or otherwise unsupported versions
  fail closed with `UnsupportedSessionMetadataVersion` instead of being
  reinterpreted through current field defaults. A normal owner mutation of a
  supported `1.0` Session rewrites it through the current `1.1` shape without
  changing Session or task identity, while pruned working memory still uses
  exact-ID `rehydrate()` rather than migration machinery.

## 0.6.3 - 2026-08-28

### Added

- `SessionStore::reopen()` and `agent-session reopen <id> --reason TEXT` bring a
  Session closed as `done` back to `active`. A governed Run binds to exactly one
  Session id, so without this transition the Run was sealed by its own close: work
  that legitimately continues afterwards - for example a follow-up change demanded
  by the closing Run's review gate - could neither reuse the bound Session (closed)
  nor a freshly started one (different id). The transition is deliberately narrow:
  only `done` reopens (`dropped` states an abandoned Session and stays final), the
  task must have no other open Session, and the required reason is recorded as a
  `Session reopened` checkpoint so it survives the cleared `closed_reason` field.

## 0.6.2 - 2026-08-21

### Added

- `SessionStore::activeForTask()`, `openForTask()` and `allForTask()` own the
  "one open governed Session per task" rule. `create()` and `rehydrate()` refuse to
  allocate parallel open working memory for the same task, while the selection
  APIs let reporting callers expose legacy or externally-corrupted ambiguity
  instead of silently picking a winner.
- `Session::$closedAt` / `$closedReason` and `SessionStore::close()` record
  *why* working memory stopped being open while that pruneable Session still
  exists. Durable lifecycle provenance that must survive Session pruning remains
  owned by the durable lifecycle package rather than leaking back into working
  memory.
- `agent-session close <id> --reason TEXT` and `agent-session list --task ID`.
- The allocation rule and `activeForTask()` both ignore ephemeral Sessions. An
  experiment is never approved and never meant to be finished, so nobody closes
  it; counting it would let a forgotten throwaway block its task's governed
  working memory permanently, which is the failure the flag exists to prevent.
  The resume lookup counts exactly what the allocation rule counts, so a state
  `create()` permits is never reported as corruption. `openForTask()` remains
  the raw view and still reports an experiment, because it is genuinely open.
- `SessionHandoffProjector` / `SessionHandoff` and `agent-session handoff <id>
  [--format md|json]` project a compact resume packet out of a Session's own
  working memory: goal, next action, latest checkpoint, recorded decisions and
  assumptions, plus validation history. The projection deliberately does not
  infer which assumptions are still unvalidated or which historical validation
  describes the current implementation. The packet is derived on read, never
  stored, so working memory stays pruneable and no second source of durable
  truth or lifecycle authority appears.
- `ValidationEvidenceStore::select()` and `ValidationEvidenceSelection` answer
  "is this obligation validated *for this exact state*?". Exact-state selection
  requires both the Contract revision and implementation snapshot. Snapshotless
  legacy observations remain readable but cannot satisfy a snapshot-bound
  currentness question. The selection reports never-recorded, superseded
  implementation, and superseded Contract revision separately instead of
  allowing historical PASS evidence to read as current.

### Changed

- A closed Session **status** is terminal. `SessionStore::setStatus()` refuses to
  reopen it or relabel it as the other closed status, and repeating the identical
  close is idempotent. `create()` allocates fresh working memory and
  `rehydrate()` restores caller-authorized historical identity, but both reject a
  task that already has open working memory.
- `SessionHandoff::recordedFailures()` exposes historical failed observations by
  name instead of implying they are the current validation verdict. Markdown
  output labels validation as history and carries Contract revision plus
  implementation snapshot identity for every observation.
- `Cli` writes to `php://output` / `php://stderr` instead of the `STDOUT` /
  `STDERR` constants, and accepts explicit streams. A PHP host embedding the CLI
  in-process can now capture or discard its output with ordinary output
  buffering, instead of installing a stream filter to silence a library it
  called itself.
- `session.json` is schema `1.1`. The added fields are optional and `1.0`
  metadata still loads unchanged.

## 0.6.1 - 2026-08-17

### Fixed

- `SessionStore::rehydrate()` can recreate pruneable working memory at an exact,
  already-authoritative Session ID after pruning or a clean checkout. It rejects
  unsafe IDs and existing paths instead of deriving a new date-based identity or
  overwriting surviving Session state.
- `dev-main` again matches the current 0.6 release line instead of advertising
  the stale `0.5.x-dev` alias.
- The README reflects the 0.5 ownership boundary and current CLI: Session owns
  pruneable working memory and Contract-revisioned validation observations, not
  the removed work-brief, approval, or Learning commands and files.

## 0.6.0 - 2026-08-15

### Changed

- **Breaking:** validation evidence may carry the deterministic implementation
  snapshot observed by the validation command. Governed consumers can now
  reject a PASS recorded for an earlier implementation state even when the
  Contract revision and command are unchanged.
- `validation record` accepts `--implementation-snapshot sha256:<digest>` and
  persists that opaque identity without trying to compute repository state in
  `agent-session` itself.

## 0.5.0 - 2026-08-12

Session becomes what its name claims: disposable working memory for one governed
Run. Everything a Run must still be able to explain after its Session is pruned
now belongs to the package that owns it.

### Removed

- **Breaking:** Session no longer owns durable approved work. `WorkBrief`,
  `WorkBriefStatus`, `WorkBriefStore`, `Approval` and `OperatingPromptSelection`
  are removed. A durable Contract and its approval are owned by `agent-loop`,
  which persists them before any Session exists.
- **Breaking:** Session no longer owns Learning close-out. `LearningDecision`,
  `LearningDecisionRecord` and `LearningDecisionStore` are removed.
  `agent-learning` owns the durable run Learning decision.

  Both removals delete a real contradiction rather than move code: while Session
  held them, pruning working memory destroyed the evidence that explained why a
  Run was allowed to close.

### Changed

- **Breaking:** validation observations are recorded against an explicit
  Contract revision, so evidence gathered for a superseded revision is
  distinguishable from evidence for the current one instead of silently
  counting.
- **Breaking:** the standalone CLI now defaults its sessions root to
  `<cwd>/.agent-loop/sessions` instead of `<cwd>/session_plan`. Explicit
  `--root` remains authoritative. Existing state is not copied, symlinked, or
  dual-written; migrate `session_plan/` explicitly or keep selecting it with
  `--root session_plan`.

### Upgrading

Consumers that read Session-owned work briefs, approvals or learning decisions
must read them from their new owners. There is no compatibility shim: a
pre-1.0 breaking migration that silently kept answering from the old location
would reintroduce exactly the ambiguity this release removes.

## 0.4.0 - 2026-08-09

### Added

- Work briefs can now seal an explicit operating-prompt policy together with the
  task goal, scope, non-goals, validation commands, tags, and behavior anchors.
  The policy contains an optional manifest source plus typed prompt selections
  with deterministic `bool|int|string` arguments. This lets an orchestrator such
  as `voku/agent-loop` approve the L2 recipe and its thresholds as part of the
  same revision that authorizes the implementation.
- Added the typed `OperatingPromptSelection` value object and JSON projection for
  operating-prompt selections. Prompt identifiers and arguments are normalized
  and validated before they enter the WorkBrief rather than being carried as
  unstructured orchestration metadata.

### Changed

- Revising operating-prompt policy creates a new candidate WorkBrief revision,
  archives the previous revision, and invalidates its approval exactly like a
  goal, scope, or validation change. Historical approvals therefore cannot
  silently authorize different prompt policy or weaker thresholds.
- `dev-main` now follows the `0.4.x-dev` release line.

### Fixed

- Validation evidence cannot claim `status=passed` with a non-zero exit code.
  Contradictory execution evidence is rejected instead of being persisted as a
  successful validation result.

## 0.3.0 - 2026-08-06

### Added

- `session start --ephemeral` marks a session as an experiment: created to try a
  command out, never approved, never meant to be finished. The flag is persisted
  as `ephemeral` in `session.json` and survives reload and status changes.
  `Session::$ephemeral` defaults to `false`, so a session written before the flag
  existed still counts as governed work - defaulting the other way would let old
  sessions quietly escape every repository gate.

### Fixed

- The binary resolved its autoloader by preferring the package's own `vendor/`
  directory. When one is present next to an installed copy - a path repository, a
  mirrored checkout, a stale local install - that autoloader wins and silently
  loads *its* dependencies instead of the project's. Found by a release-set smoke
  test that reported `Undefined property Session::$ephemeral` against an
  installed version that plainly had it. The outer autoloader is now tried first.

### Why

- A throwaway session created during a dogfood run failed the repository-wide
  `agent-loop verify` for every other session until it was explicitly dropped.
  The gate was correct; the model was missing a way to say "this was never
  governed work".

## [0.2.2] - 2026-08-02

### Added

- Work briefs may carry optional, repeatable behavior anchors (via
  `--behavior-anchor` on `brief create`/`brief revise`). Anchors preserve the
  concrete behavior that must remain true while agents plan, implement, and
  review a change. Briefs without anchors remain fully compatible.

## [0.2.1] - 2026-07-23

### Added

- Work briefs may carry optional, repeatable relevance `tags` (via `--tag` on
  `brief create`/`brief revise`), independent of `--scope` paths. Recall
  consumers such as `voku/agent-recall-compiler` can match facts against
  these tags even when a task's files share no path prefix with the fact's
  scope. Purely additive: briefs without tags decode and behave exactly as
  before.

## 0.2.0 - 2026-07-13

### Added

- Versioned, append-only validation evidence records bound to a work-brief
  revision, including command, result, exit code, timestamp, and optional
  duration.
- Explicit per-session learning decisions: `findings_recorded`,
  `no_durable_learning`, or `follow_up_required`.

## 0.1.0 - 2026-07-13

### Added

- Revisioned, session-local work briefs with explicit candidate, approved, and
  superseded states.
- `agent-session brief create`, `revise`, `approve`, and `show` commands.
- Approval metadata bound to the approved work-brief revision and an immutable
  history of superseded briefs and approvals.
