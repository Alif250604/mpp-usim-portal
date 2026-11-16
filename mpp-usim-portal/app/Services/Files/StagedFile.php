<?php

namespace App\Services\Files;

/** A validated file already written to private storage but not yet referenced by a committed row. */
final class StagedFile
{
    /**
     * @param  bool  $reused  a copy of a file the user already uploaded (proposal resubmission without a
     *                        new document). It occupies storage, so it counts towards usage, but it is never
     *                        refused by the upload quota: a revision the MPP asked for must stay possible.
     */
    public function __construct(
        public readonly string $storagePath,
        public readonly string $fileName,
        public readonly string $mimeType,
        public readonly int $fileSize,
        public readonly bool $reused = false,
    ) {
    }
}
