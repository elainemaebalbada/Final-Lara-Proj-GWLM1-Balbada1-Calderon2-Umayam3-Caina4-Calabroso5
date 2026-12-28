<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WaterOperationsAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_collector_cannot_access_meter_operations(): void
    {
        $this->actingAs(User::factory()->collector()->create());

        foreach ([
            'meter-readings.index',
            'meter-readings.create',
            'meter-issues.index',
            'meter-issues.create',
            'meter-replacements.index',
            'meter-replacements.create',
        ] as $name) {
            $this->get(route($name))->assertForbidden();
        }

        foreach ([
            'meter-readings.store',
            'meter-issues.store',
            'meter-replacements.store',
        ] as $name) {
            $this->post(route($name), [])->assertForbidden();
        }
    }

    public function test_treasurer_has_read_only_meter_access(): void
    {
        $this->actingAs(User::factory()->treasurer()->create());

        $this->get(route('meter-readings.index'))
            ->assertOk()
            ->assertDontSee(route('meter-readings.create'), false);

        $this->get(route('meter-issues.index'))
            ->assertOk()
            ->assertDontSee(route('meter-issues.create'), false);

        $this->get(route('meter-replacements.index'))
            ->assertOk()
            ->assertDontSee(route('meter-replacements.create'), false);

        foreach ([
            'meter-readings.create',
            'meter-issues.create',
            'meter-replacements.create',
        ] as $name) {
            $this->get(route($name))->assertForbidden();
        }

        foreach ([
            'meter-readings.store',
            'meter-issues.store',
            'meter-replacements.store',
        ] as $name) {
            $this->post(route($name), [])->assertForbidden();
        }
    }

    public function test_meter_reader_can_record_readings_and_issues(): void
    {
        $this->actingAs(User::factory()->meterReader()->create());

        $this->get(route('meter-readings.index'))
            ->assertOk()
            ->assertSee(route('meter-readings.create'), false);

        $this->get(route('meter-issues.index'))
            ->assertOk()
            ->assertSee(route('meter-issues.create'), false);

        $this->get(route('meter-readings.create'))->assertOk();
        $this->get(route('meter-issues.create'))->assertOk();

        $this->get(route('meter-replacements.index'))->assertOk();

        $this->get(route('meter-replacements.create'))
            ->assertForbidden();

        $this->post(route('meter-replacements.store'), [])
            ->assertForbidden();
    }

    public function test_unauthorized_users_cannot_bypass_route_middleware(): void
    {
        $readingService = app(
            \App\Services\MeterReadingService::class
        );

        $issueService = app(
            \App\Services\MeterIssueService::class
        );

        $replacementService = app(
            \App\Services\MeterReplacementService::class
        );

        $reading = new \App\Models\MeterReading();
        $issue = new \App\Models\MeterIssue();

        $actors = [
            User::factory()->collector()->create(),
            User::factory()->treasurer()->create(),
            User::factory()->admin()->inactive()->create(),
            User::factory()->admin()
                ->requiresPasswordChange()->create(),
        ];

        foreach ($actors as $actor) {
            $operations = [
                fn () => $readingService->createDraft([], $actor),

                fn () => $readingService->createBaseline(
                    \App\Enums\ReadingType::INITIAL,
                    [],
                    $actor
                ),

                fn () => $readingService->submit(
                    $reading,
                    $actor
                ),

                fn () => $readingService->reconnect(
                    [],
                    $actor,
                    'Authorization test'
                ),

                fn () => $issueService->report([], $actor),

                fn () => $replacementService->replace([], $actor),
            ];

            foreach ($operations as $operation) {
                $this->assertWaterOperationForbidden($operation);
            }
        }

        $reader = User::factory()->meterReader()->create();

        $this->assertWaterOperationForbidden(
            fn () => $replacementService->replace([], $reader)
        );

        $this->assertWaterOperationForbidden(
            fn () => $readingService->clearFlag(
                $reading,
                $reader,
                'Authorization test'
            )
        );

        $this->assertWaterOperationForbidden(
            fn () => $readingService->completeReconnection(
                $reading,
                $reader,
                'Authorization test'
            )
        );

        $this->assertWaterOperationForbidden(
            fn () => $issueService->changeStatus(
                $issue,
                \App\Enums\MeterIssueStatus::cases()[0],
                $reader
            )
        );

        $this->assertDatabaseCount('meter_readings', 0);
        $this->assertDatabaseCount('meter_issues', 0);
        $this->assertDatabaseCount('meter_replacements', 0);
        $this->assertDatabaseCount('activity_logs', 0);
    }

    private function assertWaterOperationForbidden(
        callable $operation
    ): void {
        try {
            $operation();

            $this->fail(
                'Expected the water operation to be forbidden.'
            );
        } catch (
            \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception
        ) {
            $this->assertSame(
                403,
                $exception->getStatusCode()
            );
        }
    }

    public function test_administrator_can_access_all_meter_modules(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        foreach ([
            'meter-readings.index',
            'meter-readings.create',
            'meter-issues.index',
            'meter-issues.create',
            'meter-replacements.index',
            'meter-replacements.create',
        ] as $name) {
            $this->get(route($name))->assertOk();
        }
    }
}
