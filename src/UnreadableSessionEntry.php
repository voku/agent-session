<?php

declare(strict_types=1);

namespace voku\AgentSession;

/**
 * One Session directory whose `session.json` cannot be read or decoded.
 *
 * The task a Session belongs to is recorded only inside that metadata, so an
 * unreadable entry carries no task id: nothing about it can say which task it
 * served. It is reported, never repaired or deleted by this package.
 */
final readonly class UnreadableSessionEntry
{
    public function __construct(
        /** The Session directory name, which is the id `load()` takes. */
        public string $id,
        /** The Session directory. */
        public string $path,
        public string $metadataPath,
        public string $reason,
    ) {
    }

    /** @return array{id: string, path: string, metadata_path: string, reason: string} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'path' => $this->path,
            'metadata_path' => $this->metadataPath,
            'reason' => $this->reason,
        ];
    }
}
