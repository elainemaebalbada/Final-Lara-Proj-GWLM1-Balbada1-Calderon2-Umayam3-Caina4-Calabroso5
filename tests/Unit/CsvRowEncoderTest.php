<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Reports\CsvRowEncoder;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class CsvRowEncoderTest extends TestCase
{
    private function decode(array $cells): array
    {
        $row = (new CsvRowEncoder)->encode($cells);

        return str_getcsv(substr($row, 0, -2), ',', '"', '');
    }

    public function test_formula_prefixes_are_neutralized(): void
    {
        foreach (['=1+1', '+2', '-3', '@name', '＝1', '＋2', '－3', '＠name'] as $text) {
            self::assertSame(["'".$text], $this->decode([$text]));
        }
    }

    public function test_hidden_prefixes_are_detected(): void
    {
        foreach (['  =1', "\tvalue", "\rvalue", "\nvalue", "\u{FEFF}@name", "\u{200B}+2"] as $text) {
            self::assertSame(["'".$text], $this->decode([$text]));
        }
    }

    public function test_meter_number_and_normal_text_survive_csv_round_trip(): void
    {
        $cells = ['000127', 'Caiña', 'A-B', '', '100.00'];
        self::assertSame($cells, $this->decode($cells));
    }

    public function test_quotes_commas_and_line_breaks_stay_in_their_fields(): void
    {
        $cells = ['Name",=2', "first\r\nsecond", 'A,B'];
        self::assertSame($cells, $this->decode($cells));
    }

    public function test_every_field_is_quoted_and_row_has_crlf(): void
    {
        self::assertSame('"A","B""C"'."\r\n", (new CsvRowEncoder)->encode(['A', 'B"C']));
    }

    public function test_invalid_utf8_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CsvRowEncoder)->encode(["\xFF"]);
    }

    public function test_null_bytes_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CsvRowEncoder)->encode(["\0=1"]);
    }
}
