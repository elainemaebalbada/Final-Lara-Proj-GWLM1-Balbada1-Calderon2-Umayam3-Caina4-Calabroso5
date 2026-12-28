<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Reports\CsvExportService;
use App\Services\Reports\ReportFilter;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class CsvExportServiceTest extends TestCase
{
    private const COLUMNS = ['meter_number' => 'Meter', 'amount' => 'Amount'];

    public function test_empty_report_retains_header(): void
    {
        self::assertSame('"Meter","Amount"'."\r\n", (new CsvExportService)->generate(self::COLUMNS, []));
    }

    public function test_only_selected_fields_appear_in_heading_order(): void
    {
        $rows = [
            ['amount' => '1.20', 'meter_number' => '0007', 'extra' => 'omit'],
            ['amount' => '0.00', 'meter_number' => '0008'],
        ];
        $expected = "\"Meter\",\"Amount\"\r\n\"0007\",\"1.20\"\r\n\"0008\",\"0.00\"\r\n";
        self::assertSame($expected, (new CsvExportService)->generate(self::COLUMNS, $rows));
    }

    public function test_exports_full_filtered_result(): void
    {
        $rows = [];
        for ($i = 1; $i <= 31; $i++) {
            $rows[] = ['report_date' => '2026-12-01', 'collector_id' => 3, 'id' => $i];
        }
        $rows[] = ['report_date' => '2026-12-01', 'collector_id' => 4, 'id' => 99];
        $filtered = (new ReportFilter)->apply($rows, '2026-12-01', '2026-12-31', ['collector_id' => 3]);
        $csv = (new CsvExportService)->generate(['id' => 'ID'], $filtered);
        self::assertSame(32, substr_count($csv, "\r\n"));
        self::assertStringEndsWith("\"31\"\r\n", $csv);
        self::assertStringNotContainsString('"99"', $csv);
    }

    public function test_encoder_protects_headings_and_values(): void
    {
        $csv = (new CsvExportService)->generate(['note' => '=X'], [['note' => '+2']]);
        self::assertSame("\"'=X\"\r\n\"'+2\"\r\n", $csv);
    }

    public function test_multiline_quotes_and_unicode_are_preserved(): void
    {
        $csv = (new CsvExportService)->generate(['note' => 'Note'], [['note' => "Caiña, \"A\"\nB"]]);
        self::assertSame("\"Note\"\r\n\"Caiña, \"\"A\"\"\nB\"\r\n", $csv);
    }

    public function test_null_is_blank_but_zero_is_visible(): void
    {
        $csv = (new CsvExportService)->generate(['count' => 'Count'], [['count' => null], ['count' => 0]]);
        self::assertSame("\"Count\"\r\n\"\"\r\n\"0\"\r\n", $csv);
    }

    public function test_missing_field_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CsvExportService)->generate(self::COLUMNS, [['meter_number' => '001']]);
    }

    public function test_empty_column_map_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CsvExportService)->generate([], []);
    }

    public function test_numeric_meter_number_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CsvExportService)->generate(self::COLUMNS, [['meter_number' => 7, 'amount' => '1']]);
    }

    public function test_floating_point_amount_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CsvExportService)->generate(['amount' => 'Amount'], [['amount' => 1.23]]);
    }
}
