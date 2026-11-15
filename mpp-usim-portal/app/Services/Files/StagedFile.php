<?php

namespace App\Services\Files;

/** A validated file already written to private storage but not yet referenced by a committed row. */
final class StagedFile
{
    public function __construct(
        public readonly string $storagePath,
        public readonly string $fileName,
        public readonly string $mimeType,
        public readonly int $fileSize,
    ) {
    }
}
