<?php

declare(strict_types=1);

namespace voku\AgentSession;

use RuntimeException;

final class UnsupportedSessionMetadataVersion extends RuntimeException
{
    /** The `session.json` that declares the version. */
    public readonly string $metadataPath;

    /**
     * The declared `schema_version`. Null when it is missing or not a non-empty
     * string, which includes a file that is a JSON list instead of an object.
     */
    public readonly ?string $declaredVersion;

    public function __construct(string $path, mixed $version)
    {
        $this->metadataPath = $path;
        $this->declaredVersion = is_string($version) && trim($version) !== '' ? $version : null;

        parent::__construct(sprintf(
            'Unsupported Session metadata schema version %s in %s; supported versions are 1.0 and 1.1.',
            $this->declaredVersion ?? '<missing-or-invalid>',
            $path,
        ));
    }
}
