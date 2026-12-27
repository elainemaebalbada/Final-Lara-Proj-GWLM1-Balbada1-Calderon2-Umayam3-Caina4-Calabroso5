<?php

namespace Tests\Feature;

use App\Models\CorrectionRequest;
use App\Models\User;
use App\Services\CorrectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CorrectionRecordPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_correction_has_readable_record_information(): void
    {
        $staff = User::factory()->treasurer()->create([
            'middle_name' => 'Before',
        ]);

        $this->actingAs($staff)
            ->post(route('staff-corrections.store'), [
                'field' => 'middle_name',
                'value' => 'After',
                'reason' => 'Correct employee middle name.',
            ])
            ->assertSessionHasNoErrors();

        $correction = CorrectionRequest::query()->sole();

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('correction-requests.index', [
                'correction_type' => 'MIDDLE_NAME',
            ]))
            ->assertOk()
            ->assertSee('Middle Name')
            ->assertSee($staff->employee_number)
            ->assertSee('value="MIDDLE_NAME"', false)
            ->assertViewHas('requests', function ($requests) use ($correction) {
                return $requests->getCollection()->modelKeys()
                    === [$correction->id];
            });

        $this->get(route('correction-requests.show', $correction))
            ->assertOk()
            ->assertSee('Middle Name')
            ->assertSee($staff->employee_number)
            ->assertSee('Treasurer')
            ->assertSee('Technical details')
            ->assertSee('Database Table')
            ->assertSee('Before')
            ->assertSee('After')
            ->assertSee('Review Correction Request')
            ->assertSee('d="m15 18-6-6 6-6"', false);
    }

    public function test_other_record_types_use_their_own_reference(): void
    {
        $staff = User::factory()->treasurer()->create();

        $correction = app(CorrectionService::class)->submit(
            requester: $staff,
            entityType: 'bills',
            entityKey: '99999',
            correctionType: 'BILL_AMOUNT',
            reason: 'Review billing amount.',
            requestedChanges: ['amount' => '450.00'],
            originalValues: ['amount' => '500.00'],
        );

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('correction-requests.show', $correction))
            ->assertOk()
            ->assertSee('Record #99999')
            ->assertSee('Bill Amount');
    }
}
