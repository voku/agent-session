<?php

declare(strict_types=1);

namespace voku\AgentSession;

final readonly class ValidationEvidence
{
    /** @param string|null $headCommit the commit that was checked out when the command was observed; null when unknown */
    public function __construct(
        public string $taskId,
        public int $contractRevision,
        public string $command,
        public ValidationStatus $status,
        public int $exitCode,
        public ?int $durationMs,
        public ?string $recordedBy,
        public ?string $note,
        public string $executedAt,
        public ?string $implementationSnapshot = null,
        public ?string $headCommit = null,
    ) {
    }

    /** @return array<string, int|string|null> */
    public function toArray(): array
    {
        $data = [
            'schema_version' => '2.0',
            'task_id' => $this->taskId,
            'contract_revision' => $this->contractRevision,
            'implementation_snapshot' => $this->implementationSnapshot,
            'command' => $this->command,
            'status' => $this->status->value,
            'exit_code' => $this->exitCode,
            'duration_ms' => $this->durationMs,
            'recorded_by' => $this->recordedBy,
            'note' => $this->note,
            'executed_at' => $this->executedAt,
        ];
        // Present only when it was recorded, so the digest a caller took of an older record stays the same.
        if ($this->headCommit !== null) {
            $data['head_commit'] = $this->headCommit;
        }

        return $data;
    }
}
