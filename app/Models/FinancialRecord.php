<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Application-level financial history protection. Authorized services still
 * must check actors, cross-record invariants, locks and audit atomically.
 * Direct query-builder / database writes do not invoke these events.
 */
abstract class FinancialRecord extends Model
{
    protected static function booted(): void
    {
        static::updating(function (FinancialRecord $record): void {
            $record->assertUpdateAllowed();
        });

        static::deleting(function (FinancialRecord $record): void {
            throw new LogicException('Financial records cannot be deleted.');
        });
    }

    protected function assertUpdateAllowed(): void
    {
        throw new LogicException('Financial history records cannot be modified.');
    }

    protected function onlyChanges(array $fields): bool
    {
        return array_diff(array_keys($this->getDirty()), $fields) === [];
    }
}
