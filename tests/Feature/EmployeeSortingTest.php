<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeSortingTest extends TestCase
{
    use RefreshDatabase;

    public function test_directory_uses_employee_number_ascending_by_default(): void
    {
        $admin = User::factory()->admin()->create([
            'employee_number' => 'AQ-EMP-0003',
        ]);

        User::factory()->create([
            'employee_number' => 'AQ-EMP-0002',
        ]);

        User::factory()->create([
            'employee_number' => 'AQ-EMP-0001',
        ]);

        $response = $this->actingAs($admin)
            ->get(route('users.index'));

        $response->assertOk()
            ->assertViewHas('sort', 'employee_number')
            ->assertViewHas('direction', 'asc');

        $this->assertSame(
            [
                'AQ-EMP-0001',
                'AQ-EMP-0002',
                'AQ-EMP-0003',
            ],
            $response->viewData('employees')
                ->getCollection()
                ->pluck('employee_number')
                ->all()
        );
    }

    public function test_admin_can_sort_employee_numbers_descending(): void
    {
        $admin = User::factory()->admin()->create([
            'employee_number' => 'AQ-EMP-0001',
        ]);

        User::factory()->create([
            'employee_number' => 'AQ-EMP-0002',
        ]);

        $response = $this->actingAs($admin)
            ->get(route('users.index', [
                'sort' => 'employee_number',
                'direction' => 'desc',
            ]));

        $response->assertOk();

        $this->assertSame(
            ['AQ-EMP-0002', 'AQ-EMP-0001'],
            $response->viewData('employees')
                ->getCollection()
                ->pluck('employee_number')
                ->all()
        );
    }

    public function test_admin_can_sort_employee_names_case_insensitively(): void
    {
        $admin = User::factory()->admin()->create();

        $first = User::factory()->create([
            'name' => 'anna Santos',
            'first_name' => 'anna',
            'last_name' => 'Santos',
        ]);

        $second = User::factory()->create([
            'name' => 'Zoe Reyes',
            'first_name' => 'Zoe',
            'last_name' => 'Reyes',
        ]);

        foreach (['asc', 'desc'] as $direction) {
            $response = $this->actingAs($admin)
                ->get(route('users.index', [
                    'role' => 'STAFF',
                    'sort' => 'name',
                    'direction' => $direction,
                ]));

            $response->assertOk();

            $expected = $direction === 'asc'
                ? [$first->id, $second->id]
                : [$second->id, $first->id];

            $this->assertSame(
                $expected,
                $response->viewData('employees')
                    ->getCollection()
                    ->pluck('id')
                    ->all()
            );
        }
    }

    public function test_admin_can_sort_employees_by_email(): void
    {
        $admin = User::factory()->admin()->create();

        $first = User::factory()->create([
            'email' => 'alpha@aquora.test',
        ]);

        $second = User::factory()->create([
            'email' => 'zulu@aquora.test',
        ]);

        $response = $this->actingAs($admin)
            ->get(route('users.index', [
                'role' => 'STAFF',
                'sort' => 'email',
                'direction' => 'desc',
            ]));

        $response->assertOk();

        $this->assertSame(
            [$second->id, $first->id],
            $response->viewData('employees')
                ->getCollection()
                ->pluck('id')
                ->all()
        );
    }

    public function test_admin_can_sort_by_role_and_account_status(): void
    {
        $admin = User::factory()->admin()->create([
            'employee_number' => 'AQ-EMP-0001',
        ]);

        $active = User::factory()->create([
            'employee_number' => 'AQ-EMP-0002',
            'status' => 'ACTIVE',
        ]);

        $inactive = User::factory()->create([
            'employee_number' => 'AQ-EMP-0003',
            'status' => 'INACTIVE',
        ]);

        $roleResponse = $this->actingAs($admin)
            ->get(route('users.index', [
                'sort' => 'role',
                'direction' => 'desc',
            ]));

        $roleResponse->assertOk();

        $this->assertSame(
            [$active->id, $inactive->id, $admin->id],
            $roleResponse->viewData('employees')
                ->getCollection()
                ->pluck('id')
                ->all()
        );

        $statusResponse = $this->actingAs($admin)
            ->get(route('users.index', [
                'sort' => 'status',
                'direction' => 'desc',
            ]));

        $statusResponse->assertOk();

        $this->assertSame(
            [$inactive->id, $admin->id, $active->id],
            $statusResponse->viewData('employees')
                ->getCollection()
                ->pluck('id')
                ->all()
        );
    }

    public function test_never_logged_in_employees_are_listed_last(): void
    {
        $admin = User::factory()->admin()->create();

        $older = User::factory()->create([
            'last_login_at' => now()->subDays(5),
        ]);

        $newer = User::factory()->create([
            'last_login_at' => now()->subDay(),
        ]);

        $never = User::factory()->create([
            'last_login_at' => null,
        ]);

        foreach (['asc', 'desc'] as $direction) {
            $response = $this->actingAs($admin)
                ->get(route('users.index', [
                    'role' => 'STAFF',
                    'sort' => 'last_login_at',
                    'direction' => $direction,
                ]));

            $response->assertOk();

            $expected = $direction === 'asc'
                ? [$older->id, $newer->id, $never->id]
                : [$newer->id, $older->id, $never->id];

            $this->assertSame(
                $expected,
                $response->viewData('employees')
                    ->getCollection()
                    ->pluck('id')
                    ->all()
            );
        }
    }

    public function test_sorting_preserves_search_filters_and_pagination(): void
    {
        $admin = User::factory()->admin()->create();

        User::factory()->count(12)->create([
            'first_name' => 'DirectoryTest',
            'status' => 'ACTIVE',
        ]);

        User::factory()->create([
            'first_name' => 'Excluded',
            'status' => 'INACTIVE',
        ]);

        $filters = [
            'search' => 'DirectoryTest',
            'role' => 'STAFF',
            'status' => 'ACTIVE',
            'sort' => 'email',
            'direction' => 'desc',
        ];

        $response = $this->actingAs($admin)
            ->get(route('users.index', $filters));

        $response->assertOk();

        $employees = $response->viewData('employees');

        $this->assertSame(12, $employees->total());
        $this->assertSame(10, $employees->count());
        $this->assertNotNull($employees->nextPageUrl());

        parse_str(
            parse_url($employees->nextPageUrl(), PHP_URL_QUERY),
            $query
        );

        foreach ($filters as $key => $value) {
            $this->assertSame($value, $query[$key]);
        }

        $secondPage = $this->actingAs($admin)
            ->get($employees->nextPageUrl());

        $secondPage->assertOk();

        $this->assertSame(
            2,
            $secondPage->viewData('employees')->count()
        );
    }

    public function test_invalid_sort_columns_are_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (['password', 'remember_token', 'unknown'] as $column) {
            $this->actingAs($admin)
                ->from(route('users.index'))
                ->get(route('users.index', [
                    'sort' => $column,
                    'direction' => 'asc',
                ]))
                ->assertRedirect(route('users.index'))
                ->assertSessionHasErrors('sort');
        }
    }

    public function test_invalid_sort_direction_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->from(route('users.index'))
            ->get(route('users.index', [
                'sort' => 'name',
                'direction' => 'invalid',
            ]))
            ->assertRedirect(route('users.index'))
            ->assertSessionHasErrors('direction');
    }

    public function test_directory_displays_sorting_controls(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('users.index'))
            ->assertOk()
            ->assertSee('Sort By')
            ->assertSee('name="sort"', false)
            ->assertSee('name="direction"', false)
            ->assertSee('Ascending')
            ->assertSee('Descending')
            ->assertSee('Last Login')
            ->assertSee('Employee Name');
    }

    public function test_staff_cannot_access_employee_sorting(): void
    {
        $staff = User::factory()->collector()->create();

        $this->actingAs($staff)
            ->get(route('users.index', [
                'sort' => 'name',
                'direction' => 'asc',
            ]))
            ->assertForbidden();
    }
}
