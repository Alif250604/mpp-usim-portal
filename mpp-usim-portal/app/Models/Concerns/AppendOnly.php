<?php

namespace App\Models\Concerns;

use LogicException;

/**
 * Append-only records (blueprint): proposal review snapshots, attachment
 * metadata of stored files and audit log rows are never edited or deleted
 * by the application. Corrections need a deliberate, separate workflow.
 */
trait AppendOnly
{
    protected static function bootAppendOnly(): void
    {
        static::updating(function () {
            throw new LogicException(static::class.' records are append-only and cannot be updated.');
        });

        static::deleting(function () {
            throw new LogicException(static::class.' records are append-only and cannot be deleted.');
        });
    }
}
