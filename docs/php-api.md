# PHP host integration

Lifecycle/orchestration packages should use `SessionStore` directly instead of
shelling out to the Session CLI or recreating Session storage rules.

## Quick example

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
finds more than one. The sections below are the full host integration
contract (allocation rules, handoff projection, validation-evidence selection,
embedding the CLI).

## Restoring a pruned Session

When durable workflow state already identifies the exact historical Session and
that pruneable working-memory directory has disappeared, use `rehydrate()` to
restore **that same Session identity**:

```php
<?php

declare(strict_types=1);

use voku\AgentSession\SessionStore;

$session = (new SessionStore())->rehydrate(
    $sessionsRoot,
    $exactSessionId,
    $taskId,
    $createdBy,
    $baseCommit,
);
```

## One open Session per task

A task has at most one open **governed** working-memory Session. That rule
belongs to this package: `create()` and `rehydrate()` refuse to allocate
parallel open working memory for the same task, while hosts use the owner APIs
instead of re-deriving selection from `all()`:

```php
<?php

use voku\AgentSession\AmbiguousActiveSession;
use voku\AgentSession\SessionStore;

$sessions = new SessionStore();

$open = $sessions->openForTask($sessionsRoot, $taskId);      // raw view: every open Session
$active = $sessions->activeForTask($sessionsRoot, $taskId); // governed resume: exactly one, or null
```

`activeForTask()` throws `AmbiguousActiveSession` — carrying the task id and the
offending Session ids — when legacy or externally modified state contains more
than one open Session. A host that only renders state uses `openForTask()` and
counts, because "two are open" is something a human has to resolve, not
something the store may hide by picking a winner.

An **ephemeral** Session is outside that rule in both directions: it never
blocks a governed Session, and a governed Session never blocks it. An experiment
is created to try a command out, is never approved and is never meant to be
finished — so nobody closes it, and counting it would let a forgotten throwaway
block the real work for its task forever.

`activeForTask()` skips experiments for the same reason, so the resume lookup
counts exactly what the allocation rule counts. Permitting a state at `create()`
that `activeForTask()` then called corruption would be two definitions of
"active" inside one class. `openForTask()` remains the honest raw view — for
reporting, and for resolving a session id a human typed — because an experiment
is genuinely open; it is just not what a governed Run resumes.

## Unreadable Session metadata

A Session directory whose `session.json` cannot be read or decoded is
**unreadable**. The task a Session belongs to is recorded only inside that file,
and Session ids do not identify a task: `create()` derives the id from a
caller-supplied slug, and `rehydrate()` accepts any path-safe id, each for any
task id. So the store cannot prove that an unreadable entry belongs to some
*other* task, and it does not guess.

- `allForTask()`, `openForTask()`, `activeForTask()` and governed `create()` /
  `rehydrate()` fail closed with `UnreadableSessionMetadata` while any Session
  under the root is unreadable: skipping it could hide a second open governed
  Session for the task being asked about.
- `all()` fails closed the same way rather than returning a partial list.
- `load()` of the unreadable id throws `UnreadableSessionMetadata`.
- `prune()` never removes an unreadable Session and does not abort on one.

`UnreadableSessionMetadata` is a `RuntimeException`, so existing catches keep
working, and it carries the offending entries so a host can route a repair or
removal instead of parsing the message:

```php
<?php

use voku\AgentSession\UnreadableSessionMetadata;

try {
    $active = $sessions->activeForTask($sessionsRoot, $taskId);
} catch (UnreadableSessionMetadata $unreadable) {
    $unreadable->taskId;          // the task that could not be selected, or null
    $unreadable->sessionIds();    // directory names, the ids load() takes
    $unreadable->metadataPaths(); // the session.json files to repair or remove
    $unreadable->entries;         // list<UnreadableSessionEntry> with id, path, metadataPath, reason
}
```

Reporting and housekeeping callers that must render the rest of the store use
`listing()`, described below. `readable()` and `unreadable()` are its first two
groups as separate calls; neither fails on an unreadable Session:

```php
$sessions->readable($sessionsRoot);   // list<Session>: every Session that can be read
$sessions->unreadable($sessionsRoot); // list<UnreadableSessionEntry>: every one that cannot
```

Task selection must not be rebuilt on `readable()`. An **unsupported schema
version** is not unreadable: the file decodes, it was written by an owner this
store does not understand, and `load()`, `all()`, `readable()`, the task-scoped
lookups, governed `create()` / `rehydrate()` and `prune()` keep failing closed
with `UnsupportedSessionMetadataVersion`. `unreadable()` does not list it.

### Listing a store that holds a Session of an unsupported version

`readable()` throws while one Session under the root declares an unsupported
schema version, so one such Session would hide every other one from a report.
`listing()` does not throw for metadata content. It sorts every Session
directory under the root into three groups. A Session directory is what
`exists()` accepts: a real directory directly under the root that holds a
regular `session.json`. A symlinked directory, a directory without
`session.json`, one whose `session.json` is a symlink or not a regular file, and
a directory the process may not enter are in none of the groups.

```php
$listing = $sessions->listing($sessionsRoot); // SessionListing

$listing->sessions;    // list<Session>: readable, oldest id first
$listing->unreadable;  // list<UnreadableSessionEntry>: session.json cannot be read or decoded
$listing->unsupported; // list<UnsupportedSessionVersionEntry>: no schema version this store reads

foreach ($listing->unsupported as $entry) {
    $entry->id;              // directory name, the id load() takes
    $entry->path;            // the Session directory
    $entry->metadataPath;    // its session.json
    $entry->declaredVersion; // e.g. "9.9", or null
}
```

`declaredVersion` is null when `schema_version` is missing or not a non-empty
string. That includes a `session.json` that is a JSON list instead of an object:
`load()` has always thrown `UnsupportedSessionMetadataVersion` for it, so it is
listed here and not under `unreadable`.

An unsupported entry carries no task id and no status: nothing else in that
file is interpreted. Task selection must not be rebuilt on `listing()` either.
While `unreadable` or `unsupported` is non-empty, `sessions` is not proof of
"every Session of a task"; use `allForTask()`, `openForTask()` or
`activeForTask()`, which fail closed.

`listing()` takes no store lock: like `readable()`, it can fail with "Session
not found" when a Session is removed while it runs.

`UnsupportedSessionMetadataVersion` carries the same facts as typed properties,
`metadataPath` and `declaredVersion`, so a host that catches it does not parse
the message.

## Retiring working memory

A Session that stops being open can record **why** while that pruneable Session
still exists:

```php
$sessions->close($session, SessionStatus::DROPPED, 'superseded by approved Contract revision 2');
```

`dropped` may be written both by a human abandoning a task and by a governed
owner whose newer approved Contract revision superseded the Run that Session
served. Those are different facts, so the Session records the reason instead of
trying to infer it later. The reason lives in `session.json` and disappears when
the Session is pruned. Any lifecycle provenance that must survive pruning remains
the responsibility of the durable owner, for example the governed Run history.

`close()` and `setStatus()` cannot relabel a closed Session; repeating an identical
close is a no-op. A `DONE` Session can, however, be reopened under the exact
same identity with `SessionStore::reopen($session, $reason)` when a governed owner
needs further work after finish (for example, to address review findings). This
requires a non-empty reason and no conflicting open Session for the task; it
records a checkpoint. `DROPPED` Sessions cannot be reopened, and the caller must
still enforce any required governed approval.

Use `create()` for genuinely fresh working memory and `rehydrate()` for
caller-authorized historical identity. Both refuse to create parallel open
working memory for a task that already has an open governed Session.

## Resuming a session

A fresh agent picking up an existing Session does not need the whole
working-memory directory; it needs a compact projection of what the previous one
recorded:

```bash
agent-session handoff 2026-06-07-remove-session-access
```

```php
$handoff = (new SessionHandoffProjector())->project($session);

$handoff->nextAction;         // the recorded next concrete step, or null
$handoff->latestCheckpoint;
$handoff->decisions;          // titles; reasoning stays in decisions.md
$handoff->assumptions;        // recorded assumptions, without claiming current validity
$handoff->recordedFailures(); // historical failed observations, not a current-state verdict
$handoff->isResumable();      // false once the Session status is closed
```

The packet is **derived on read and never stored**. Working memory stays
pruneable, and the handoff does not become a second source of durable truth or a
new lifecycle authority.

Validation in the handoff is explicitly **history**. It carries each observation's
Contract revision and implementation snapshot (or `unbound`), but it does not
claim that an old PASS or failure describes the current implementation. Current
validation is selected separately by an owner that knows the current Contract
revision and implementation snapshot.

The projector also reports absence honestly. A section still holding its
scaffold placeholder, or a plan the agent rewrote without the expected headings,
is reported as empty rather than guessed at.

## Selecting validation evidence

`validation-evidence.jsonl` is append-only, so it keeps observations recorded
against earlier Contract revisions and earlier implementation content. Asking
whether a command is validated is therefore a question about *binding*, not
about presence:

```php
<?php

use voku\AgentSession\ValidationEvidenceStore;

$selection = (new ValidationEvidenceStore())->select(
    $session,
    $contractRevision,
    $implementationSnapshot, // required: sha256:<64 lowercase hex>
    $contractValidationCommands,
);

$selection->isFullyObserved(); // every obligation has an observation for this exact state
$selection->isPassing();       // ...and all of those current observations passed
$selection->stale();           // observations exist, but only for superseded state
$selection->missing;           // never observed at all
```

Exact-state selection requires the implementation snapshot. Snapshotless legacy
observations may still be stored and read, but they cannot satisfy a
snapshot-bound currentness question. A caller that cannot compute the current
implementation identity cannot safely downgrade the question to revision-only
and promote historical evidence to a current PASS.

`isFullyObserved()` deliberately says nothing about pass/fail: an honest
recorded failure is a complete answer about the current state. A close gate asks
`isPassing()`.

The three negative answers stay apart — `missing`, `supersededByImplementation`,
`supersededByRevision` — because "the code moved after this passed" and "this
was never run" call for different actions, and collapsing them is exactly what
lets a superseded PASS read as current.

## Embedding the CLI

`Cli` writes to `php://output` and `php://stderr`, and accepts explicit streams:

```php
$cli = new Cli(out: $ownStream, err: $ownErrorStream);
```

A host assembling a structured response can therefore capture or discard CLI
output with ordinary output buffering, instead of installing a stream filter to
silence a library it called in-process.

Use `create()` when a genuinely new Session is required. Use `rehydrate()` only
when a durable owner already supplies the exact Session id to restore after
working memory was pruned. Rehydration does not invent Task, Contract, Run, or
approval authority and must not be used to silently rebind a governed Run to a
different active Session.

That distinction is intentional:

- `create()` allocates fresh pruneable working context and refuses a parallel open Session;
- `rehydrate()` restores caller-authorized historical identity and refuses a parallel open Session;
- Session state remains pruneable either way;
- durable lifecycle identity remains owned outside this package.

Host code should treat conflicting or unreadable existing Session state as an
explicit failure rather than deleting or replacing it to make a resume succeed.
