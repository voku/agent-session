<?php

declare(strict_types=1);

namespace voku\AgentSession;

use InvalidArgumentException;
use RuntimeException;

/**
 * One or more Session directories hold `session.json` that cannot be read or
 * decoded, so the store cannot answer a question that depends on them.
 *
 * A task-scoped lookup fails with this when any Session under the root is
 * unreadable: the task a Session belongs to is recorded only inside its
 * metadata, and neither `create()` (caller slug) nor `rehydrate()` (caller id)
 * ties the directory name to the task, so the store cannot prove that an
 * unreadable entry is not another open governed Session for that task.
 *
 * The unreadable entries are carried as typed values so a caller can route a
 * repair or removal instead of parsing this message. It stays a
 * RuntimeException, which is what the store threw for this case before.
 */
final class UnreadableSessionMetadata extends RuntimeException
{
    /**
     * @param list<UnreadableSessionEntry> $entries
     * @param string|null $taskId the task whose Sessions could not be selected, when the lookup was task-scoped
     */
    public function __construct(
        public readonly array $entries,
        public readonly ?string $taskId = null,
    ) {
        if ($entries === []) {
            throw new InvalidArgumentException('UnreadableSessionMetadata requires at least one unreadable entry.');
        }

        $details = array_map(
            static fn (UnreadableSessionEntry $entry): string => sprintf('%s: %s', $entry->metadataPath, $entry->reason),
            $entries,
        );
        $message = count($entries) === 1
            ? sprintf('Invalid session metadata in %s', $details[0])
            : sprintf('Invalid session metadata in %d Sessions: %s', count($entries), implode('; ', $details));
        if ($taskId !== null) {
            $message .= sprintf(
                '. Sessions for task %s cannot be selected while unreadable Session metadata exists, because any unreadable Session might belong to that task; repair or remove it first',
                $taskId,
            );
        }

        parent::__construct($message);
    }

    /** @return list<string> the unreadable Session ids (directory names) */
    public function sessionIds(): array
    {
        return array_map(static fn (UnreadableSessionEntry $entry): string => $entry->id, $this->entries);
    }

    /** @return list<string> the unreadable Session directories */
    public function paths(): array
    {
        return array_map(static fn (UnreadableSessionEntry $entry): string => $entry->path, $this->entries);
    }

    /** @return list<string> the unreadable `session.json` files */
    public function metadataPaths(): array
    {
        return array_map(static fn (UnreadableSessionEntry $entry): string => $entry->metadataPath, $this->entries);
    }
}
