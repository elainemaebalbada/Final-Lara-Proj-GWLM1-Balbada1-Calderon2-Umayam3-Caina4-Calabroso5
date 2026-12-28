<?php

namespace Tests\Feature;

use App\Enums\CorrectionStatus;
use App\Enums\UserStatus;
use Tests\TestCase;

class MemberOneStatusBadgeTest extends TestCase
{
    public function test_correction_badges_distinguish_approval_from_execution(): void
    {
        foreach ([
            [CorrectionStatus::PENDING, 'Pending', 'warning'],
            [CorrectionStatus::APPROVED, 'Approved', 'info'],
            [CorrectionStatus::REJECTED, 'Rejected', 'danger'],
            [CorrectionStatus::EXECUTED, 'Executed', 'success'],
        ] as [$status, $label, $variant]) {
            $this->blade('<x-status-badge :status="$status" :label="$status->label()" />', compact('status'))
                ->assertSeeText($label)->assertSee('aq-badge-'.$variant);
        }
    }

    public function test_employee_badges_keep_readable_status_labels(): void
    {
        foreach ([[UserStatus::ACTIVE, 'success'], [UserStatus::INACTIVE, 'danger']] as [$status, $variant]) {
            $this->blade('<x-status-badge :status="$status" :label="$status->label()" />', compact('status'))
                ->assertSeeText($status->label())->assertSee('aq-badge-'.$variant);
        }
    }
}
