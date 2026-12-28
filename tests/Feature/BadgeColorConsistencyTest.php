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
            'ACTIVE' => 'success',
            'EXECUTED' => 'success',
            'PAID' => 'success',
            'RECONCILED' => 'success',

            'APPROVED' => 'info',
            'SCHEDULED' => 'info',
            'ISSUED' => 'info',
            'RECORDED' => 'info',

            'PENDING' => 'warning',
            'UNPAID' => 'warning',
            'PARTIALLY_PAID' => 'warning',
            'UNDER_REVIEW' => 'warning',

            'INACTIVE' => 'danger',
            'REJECTED' => 'danger',
            'OVERDUE' => 'danger',
            'VOIDED' => 'danger',

            'DRAFT' => 'neutral',
            'SUPERSEDED' => 'neutral',
        ];

        foreach ($statuses as $status => $expected) {
            $this->blade(
                '<x-status-badge :status="$status" />',
                compact('status')
            )
                ->assertSee('aq-badge-'.$expected);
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
