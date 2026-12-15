<?php

namespace Tests\Unit;

use App\Services\Alkus\InvoiceExtraction;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

class AlkusInvoiceExtractionTest extends TestCase
{
    public function test_orders_lines_by_page_and_printed_row_number(): void
    {
        // AI returned page 2 before page 1, with the printed row numbers preserved.
        $lines = [
            ['name' => 'Str2 prva', 'page' => 2, 'rowNo' => 24],
            ['name' => 'Str2 druga', 'page' => 2, 'rowNo' => 25],
            ['name' => 'Str1 prva', 'page' => 1, 'rowNo' => 1],
            ['name' => 'Str1 druga', 'page' => 1, 'rowNo' => 2],
        ];

        $ordered = $this->orderLines($lines);

        $this->assertSame([1, 2, 24, 25], array_column($ordered, 'rowNo'));
        $this->assertSame(['Str1 prva', 'Str1 druga', 'Str2 prva', 'Str2 druga'], array_column($ordered, 'name'));
    }

    public function test_keeps_ai_order_when_any_row_number_is_missing(): void
    {
        $lines = [
            ['name' => 'Bez broja', 'page' => 1, 'rowNo' => null],
            ['name' => 'S brojem', 'page' => 1, 'rowNo' => 1],
        ];

        $this->assertSame(['Bez broja', 'S brojem'], array_column($this->orderLines($lines), 'name'));
    }

    private function orderLines(array $lines): array
    {
        $extraction = (new ReflectionClass(InvoiceExtraction::class))->newInstanceWithoutConstructor();

        return (new ReflectionMethod($extraction, 'orderLines'))->invoke($extraction, $lines);
    }
}
