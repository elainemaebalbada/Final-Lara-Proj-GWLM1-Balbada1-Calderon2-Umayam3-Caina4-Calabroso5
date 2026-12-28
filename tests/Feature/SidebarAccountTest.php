<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SidebarAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_account_actions_are_outside_scrollable_navigation(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('x-ref="sidebarNavigation"', false)
            ->assertSee('data-scroll-key="aquora:sidebar-scroll:'.$admin->id.'"', false)
            ->assertSee('User Management')
            ->assertDontSee('Employee account menu');

        $html = $response->getContent();

        $this->assertStringContainsString('</nav>', $html);
        $this->assertStringContainsString('id="aquora-account"', $html);

        $this->assertGreaterThan(
            strpos($html, '</nav>'),
            strpos($html, 'id="aquora-account"')
        );

        $account = substr($html, strpos($html, 'id="aquora-account"'));

        $profileLink = explode('</a>', $account, 2)[0];

        $this->assertStringContainsString('href="'.route('profile.edit').'"', $profileLink);
        $this->assertStringContainsString(e($admin->full_name), $profileLink);
        $this->assertStringContainsString(e($admin->role_label), $profileLink);
        $this->assertStringContainsString('method="POST" action="'.route('logout').'"', $account);
        $this->assertStringContainsString('name="_token"', $account);
        $this->assertStringContainsString('@submit="clearSidebarScroll()"', $account);
        $this->assertSame(1, substr_count($html, 'action="'.route('logout').'"'));
    }

    public function test_all_staff_roles_have_profile_and_sign_out_controls(): void
    {
        foreach ([
            User::factory()->collector()->create(),
            User::factory()->treasurer()->create(),
            User::factory()->meterReader()->create(),
        ] as $staff) {
            $this->actingAs($staff)
                ->get(route('dashboard'))
                ->assertOk()
                ->assertSee('id="aquora-account"', false)
                ->assertSee('aria-label="Employee Profile"', false)
                ->assertSee('aria-label="Sign out"', false)
                ->assertSee($staff->role_label)
                ->assertDontSee('User Management');
        }
    }
}
