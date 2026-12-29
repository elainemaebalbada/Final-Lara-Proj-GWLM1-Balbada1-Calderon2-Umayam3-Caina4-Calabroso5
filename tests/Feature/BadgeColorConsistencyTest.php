<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use Tests\TestCase;

class BadgeColorConsistencyTest extends TestCase
{
    public function test_employee_roles_have_distinct_badge_colors(): void
    {
        $role = UserRole::ADMIN;

        $this->blade(
            '<x-role-badge :role="$role" />',
            compact('role')
        )
            ->assertSeeText('Administrator')
            ->assertSee('bg-purple-100')
            ->assertSee('text-purple-800');

        $role = UserRole::STAFF;

        $this->blade(
            '<x-role-badge :role="$role" />',
            compact('role')
        )
            ->assertSeeText('Staff')
            ->assertSee('aq-badge-info');
    }

    public function test_workflow_statuses_follow_consistent_colors(): void
    {
        $statuses = [
            'ACTIVE' => 'aq-badge-success',
            'PAID' => 'aq-badge-success',
            'RECONCILED' => 'aq-badge-success',
            'COMPLETED' => 'aq-badge-success',
            'RESOLVED' => 'aq-badge-success',
            'VALID' => 'aq-badge-success',
            'EXECUTED' => 'aq-badge-success',
            'APPROVED' => 'aq-badge-info',
            'SUBMITTED' => 'aq-badge-info',
            'ISSUED' => 'aq-badge-info',
            'SCHEDULED' => 'aq-badge-info',
            'RECORDED' => 'aq-badge-info',
            'REPORTED' => 'aq-badge-info',
            'PENDING' => 'aq-badge-warning',
            'PENDING_APPROVAL' => 'aq-badge-warning',
            'UNPAID' => 'aq-badge-warning',
            'FLAGGED' => 'aq-badge-warning',
            'OPEN' => 'aq-badge-warning',
            'UNDER_INSPECTION' => 'aq-badge-warning',
            'INACTIVE' => 'aq-badge-danger',
            'OVERDUE' => 'aq-badge-danger',
            'REJECTED' => 'aq-badge-danger',
            'REVERSED' => 'aq-badge-danger',
            'VOIDED' => 'aq-badge-danger',
            'DRAFT' => 'aq-badge-neutral',
            'BILLED' => 'bg-teal-100 text-teal-800',
            'PARTIALLY_PAID' => 'bg-sky-100 text-sky-800',
            'UNDER_REVIEW' => 'bg-violet-100 text-violet-800',
            'SUPERSEDED' => 'bg-violet-100 text-violet-800',
            'REPLACED' => 'bg-violet-100 text-violet-800',
            'DISCONNECTED' => 'bg-orange-100 text-orange-800',
            'DISCREPANCY' => 'bg-orange-100 text-orange-800',
            'CANCELLED' => 'bg-slate-600 text-white',
        ];

        foreach ($statuses as $status => $expected) {
            $this->blade(
                '<x-status-badge :status="$status" />',
                compact('status')
            )
                ->assertSee($expected);
        }
    }

    public function test_audit_actions_follow_semantic_colors(): void
    {
        $actions = [
            'EMPLOYEE_CREATED' => 'aq-badge-success',
            'EMPLOYEE_ACTIVATED' => 'aq-badge-success',
            'CORRECTION_EXECUTED' => 'aq-badge-success',

            'EMPLOYEE_UPDATED' => 'aq-badge-info',
            'CORRECTION_APPROVED' => 'aq-badge-info',
            'SYSTEM_SETTING_UPDATED' => 'aq-badge-info',

            'CORRECTION_REQUESTED' => 'aq-badge-warning',
            'EMPLOYEE_PASSWORD_RESET' => 'aq-badge-warning',

            'EMPLOYEE_ROLE_CHANGED' => 'bg-purple-100',

            'EMPLOYEE_DEACTIVATED' => 'aq-badge-danger',
            'CORRECTION_REJECTED' => 'aq-badge-danger',
        ];

        foreach ($actions as $action => $expected) {
            $this->blade(
                '<x-audit-action-badge :action="$action" />',
                compact('action')
            )
                ->assertSeeText($action)
                ->assertSee($expected);
        }
    }

    public function test_unknown_audit_actions_use_neutral_colors(): void
    {
        $action = 'FUTURE_MODULE_ACTION';

        $this->blade(
            '<x-audit-action-badge :action="$action" />',
            compact('action')
        )
            ->assertSeeText($action)
            ->assertSee('aq-badge-neutral');
    }

    public function test_missing_role_uses_neutral_badge(): void
    {
        $role = null;

        $this->blade(
            '<x-role-badge :role="$role" />',
            compact('role')
        )
            ->assertSeeText('Unassigned')
            ->assertSee('aq-badge-neutral');
    }
}
