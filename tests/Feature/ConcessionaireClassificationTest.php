<?php

namespace Tests\Feature;

use App\Models\ConcessionaireClassification;
use App\Models\User;
use Database\Seeders\ClassificationSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class ConcessionaireClassificationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Create an administrator for classification ownership.
     */
    private function createAdmin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_seeder_creates_four_initial_classifications(): void
    {
        $this->createAdmin();

        $this->seed(ClassificationSeeder::class);

        $this->assertDatabaseCount(
            'concessionaire_classifications',
            4
        );

        $expected = [
            'RES' => 'Residential',
            'COM' => 'Commercial',
            'INS' => 'Institutional',
            'IND' => 'Industrial',
        ];

        foreach ($expected as $code => $name) {
            $this->assertDatabaseHas(
                'concessionaire_classifications',
                [
                    'code' => $code,
                    'name' => $name,
                    'status' => 'ACTIVE',
                ]
            );
        }
    }

    public function test_repeated_seeding_does_not_duplicate_classifications(): void
    {
        $this->createAdmin();

        $this->seed(ClassificationSeeder::class);

        $originalIds = ConcessionaireClassification::query()
            ->orderBy('id')
            ->pluck('id')
            ->all();

        $this->seed(ClassificationSeeder::class);

        $this->assertDatabaseCount(
            'concessionaire_classifications',
            4
        );

        $this->assertSame(
            $originalIds,
            ConcessionaireClassification::query()
                ->orderBy('id')
                ->pluck('id')
                ->all()
        );
    }

    public function test_seeder_requires_an_active_administrator(): void
    {
        $this->expectException(RuntimeException::class);

        $this->expectExceptionMessage(
            'An active administrator account is required'
        );

        $this->seed(ClassificationSeeder::class);
    }

    public function test_classification_belongs_to_its_creator(): void
    {
        $admin = $this->createAdmin();

        $classification = ConcessionaireClassification::create([
            'code' => 'RES',
            'name' => 'Residential',
            'description' => 'Residential water connections.',
            'status' => 'ACTIVE',
            'created_by' => $admin->id,
        ]);

        $this->assertTrue(
            $classification->creator->is($admin)
        );
    }

    public function test_active_scope_returns_only_active_classifications(): void
    {
        $admin = $this->createAdmin();

        ConcessionaireClassification::create([
            'code' => 'RES',
            'name' => 'Residential',
            'status' => 'ACTIVE',
            'created_by' => $admin->id,
        ]);

        ConcessionaireClassification::create([
            'code' => 'COM',
            'name' => 'Commercial',
            'status' => 'INACTIVE',
            'created_by' => $admin->id,
        ]);

        $activeClassifications =
            ConcessionaireClassification::active()->get();

        $this->assertCount(1, $activeClassifications);

        $this->assertSame(
            'RES',
            $activeClassifications->first()->code
        );
    }

    public function test_classification_code_must_be_unique(): void
    {
        $admin = $this->createAdmin();

        ConcessionaireClassification::create([
            'code' => 'RES',
            'name' => 'Residential',
            'status' => 'ACTIVE',
            'created_by' => $admin->id,
        ]);

        $this->expectException(QueryException::class);

        ConcessionaireClassification::create([
            'code' => 'RES',
            'name' => 'Another Classification',
            'status' => 'ACTIVE',
            'created_by' => $admin->id,
        ]);
    }

    public function test_classification_name_must_be_unique(): void
    {
        $admin = $this->createAdmin();

        ConcessionaireClassification::create([
            'code' => 'RES',
            'name' => 'Residential',
            'status' => 'ACTIVE',
            'created_by' => $admin->id,
        ]);

        $this->expectException(QueryException::class);

        ConcessionaireClassification::create([
            'code' => 'RES2',
            'name' => 'Residential',
            'status' => 'ACTIVE',
            'created_by' => $admin->id,
        ]);
    }
}
