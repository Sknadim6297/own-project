<?php

namespace App\Models\Concerns;

use LogicException;

trait AppendOnly
{
    protected static function bootAppendOnly(): void
    {
        static::updating(function () {
            throw new LogicException('Append-only records cannot be updated.');
        });

        static::deleting(function () {
            throw new LogicException('Append-only records cannot be deleted.');
        });
    }
}
