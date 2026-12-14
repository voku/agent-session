<?php

declare(strict_types=1);

namespace voku\AgentSession;

/**
 * Every Session directory under one sessions root, sorted into what this store
 * can read, what it cannot decode, and what has no schema version it reads.
 * `SessionStore::listing()` builds it without throwing for metadata content, so
 * a report can render all three groups. A directory that holds no regular
 * `session.json` is not a Session directory and is in none of them.
 *
 * It is a report, not a selection: the two non-readable groups carry no task
 * id, so `sessions` is not "every Session of a task" while either is non-empty.
 */
final readonly class SessionListing
{
    /**
     * @param list<Session> $sessions readable Sessions, oldest id first
     * @param list<UnreadableSessionEntry> $unreadable `session.json` cannot be read or decoded, ordered by id
     * @param list<UnsupportedSessionVersionEntry> $unsupported `session.json` decodes but has no schema version this store reads, ordered by id
     */
    public function __construct(
        public array $sessions,
        public array $unreadable,
        public array $unsupported,
    ) {
    }
}
