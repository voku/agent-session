# Concepts

A *task* is durable intent. A *session* is the temporary context an agent needs
to finish it. That context should help the current task and then be pruned; it
is **not** project memory and must not quietly become durable architecture.
This package keeps that layer explicit, claimable and bounded.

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
| `session.json` | Claim metadata that lets agents see who owns a Session: `claimed_by`, `claimed_at`, `base_commit` (the `claim` refusal is a sequential check, not a lock against concurrent claims) |
| `plan.md`, `assumptions.md`, `decisions.md` | What the agent intends, assumed and decided |
| `validation-evidence.jsonl` | Executions recorded against the Contract revision that required them; a record cannot claim `passed` with a non-zero exit code |
| `checkpoints/` | Numbered, resumable progress notes |
