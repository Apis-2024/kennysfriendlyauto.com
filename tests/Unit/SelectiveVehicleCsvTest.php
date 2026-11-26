<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\SelectiveVehicleCsv;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SelectiveVehicleCsvTest extends TestCase
{
    public function test_prices_are_exact_decimal_strings_without_float_rounding(): void
    {
        foreach (['$20,999' => '20999.00', '$43,499' => '43499.00', '$98,999' => '98999.00', ' $ 1,234.5 ' => '1234.50', '9999999999.99' => '9999999999.99', '$0.01' => '0.01'] as $input => $expected) {
            $this->assertSame($expected, SelectiveVehicleCsv::price($input));
        }
    }

    public function test_csv_requires_valid_structure_and_authoritative_headers(): void
    {
        $header = "Original Vin,final price,stock,Name,Our VIN\n";
        foreach (['', 'Original Vin,Orig Price,stock,Name,Our VIN', $header.'vin,"unclosed,stock,name,', $header.'vin,$1,stock', $header.'vin,$1,stock,na"me,', "Original Vin,final price,stock,Name,Name,Our VIN\n", $header."\xFF"] as $input) {
            $path = tempnam(sys_get_temp_dir(), 'selective-csv-');
            file_put_contents($path, $input);
            try {
                try {
                    SelectiveVehicleCsv::read($path);
                    $this->fail('Malformed CSV was accepted.');
                } catch (RuntimeException $exception) {
                    $this->assertNotSame('', $exception->getMessage());
                }
            } finally {
                unlink($path);
            }
        }
    }

    public function test_bom_crlf_quoted_multiline_fields_blank_rows_and_stock_zeros(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'selective-csv-');
        file_put_contents($path, "\xEF\xBB\xBFOriginal Vin,final price,stock,Name,Our VIN,\r\n vin ,\"$20,999\",HM00001,\"Vehicle\nName\",,\r\n,,,,,notes\r\n\r\n");
        try {
            $rows = SelectiveVehicleCsv::read($path);
            $this->assertCount(1, $rows);
            $this->assertSame('VIN', $rows[0]['Original Vin']);
            $this->assertSame('HM00001', $rows[0]['stock']);
            $this->assertSame("Vehicle\nName", $rows[0]['Name']);
        } finally {
            unlink($path);
        }
    }
}
