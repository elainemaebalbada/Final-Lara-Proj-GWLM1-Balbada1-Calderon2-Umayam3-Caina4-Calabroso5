<?php

declare(strict_types=1);

namespace App\Services\Reconciliation;

use DomainException;
use InvalidArgumentException;

final class SelfReconciliationGuard
{
    /**
     * Compare trusted users.id values. Role permissions are checked separately.
     * This rule applies even when an administrator requests an override.
     */
    public function assertIndependent(int $collectorId, int $reviewerId): void
    {
        if ($collectorId < 1 || $reviewerId < 1) {
            throw new InvalidArgumentException('Both employee IDs must be positive.');
        }

        if ($collectorId === $reviewerId) {
            throw new DomainException('Employees cannot reconcile their own collections.');
        }
    }
}
