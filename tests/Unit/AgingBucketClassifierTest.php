<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Reports\AgingBucketClassifier;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class AgingBucketClassifierTest extends TestCase
{
    public function test_before_and_on_due_date_are_current(): void
    {
        $classifier = new AgingBucketClassifier;
        self::assertSame('Current', $classifier->classify('2026-01-01', '2025-12-31'));
        self::assertSame('Current', $classifier->classify('2026-01-01', '2026-01-01'));
    }

    public function test_each_overdue_boundary_uses_original_due_date(): void
    {
        $classifier = new AgingBucketClassifier;
        foreach ([
            '2026-01-02' => '1-30',
            '2026-01-31' => '1-30',
            '2026-02-01' => '31-60',
            '2026-03-02' => '31-60',
            '2026-03-03' => '61-90',
            '2026-04-01' => '61-90',
            '2026-04-02' => '>90',
        ] as $cutoff => $expected) {
            self::assertSame($expected, $classifier->classify('2026-01-01', $cutoff), $cutoff);
        }
    }

    public function test_leap_day_counts_toward_age(): void
    {
        self::assertSame('31-60', (new AgingBucketClassifier)->classify('2024-02-01', '2024-03-03'));
    }

    public function test_impossible_due_date_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new AgingBucketClassifier)->classify('2026-02-29', '2026-03-01');
    }

    public function test_relative_cutoff_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new AgingBucketClassifier)->classify('2026-01-01', 'today');
    }
}
