<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Reconciliation\SelfReconciliationGuard;
use DomainException;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SelfReconciliationGuardTest extends TestCase
{
    public function test_same_employee_is_blocked_regardless_of_current_role(): void
    {
        $this->expectException(DomainException::class);
        (new SelfReconciliationGuard)->assertIndependent(3, 3);
    }

    public function test_different_employees_pass_the_identity_check(): void
    {
        $this->expectNotToPerformAssertions();
        (new SelfReconciliationGuard)->assertIndependent(3, 6);
    }

    public function test_missing_collector_represented_by_zero_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new SelfReconciliationGuard)->assertIndependent(0, 6);
    }

    public function test_negative_reviewer_id_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new SelfReconciliationGuard)->assertIndependent(3, -1);
    }
}
