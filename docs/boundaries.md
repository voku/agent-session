# Boundaries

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
