<?php

declare(strict_types=1);

namespace voku\AgentSession;

/**
 * One Session directory whose `session.json` decodes but carries no schema
 * version this store reads: `load()` throws `UnsupportedSessionMetadataVersion`
 * for it.
 *
 * It is not an unreadable entry. In the usual case the file is intact and was
 * written by an owner this store does not understand. Nothing else in it is
 * interpreted, so the entry carries no task id and no status. It is reported,
 * never upgraded, repaired or deleted by this package.
 */
final readonly class UnsupportedSessionVersionEntry
{
    public function __construct(
        /** The Session directory name, which is the id `load()` takes. */
        public string $id,
        /** The Session directory. */
        public string $path,
        public string $metadataPath,
        /**
         * The declared `schema_version`. Null when the file declares none this
         * store can name: the field is missing or not a non-empty string, or
         * the file is a JSON list instead of an object.
         */
        public ?string $declaredVersion,
    ) {
    }
}
