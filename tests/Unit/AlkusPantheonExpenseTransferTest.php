<?php

namespace Tests\Unit;

use App\Services\Alkus\InvoiceAmountCalculation;
use App\Services\Alkus\PantheonExpenseTransfer;
use Illuminate\Validation\ValidationException;
use ReflectionMethod;
use Tests\TestCase;

class AlkusPantheonExpenseTransferTest extends TestCase
{
    public function test_reconciles_vat_rounded_on_the_scanned_invoice_subtotal(): void
    {
        [$lines, $totals] = $this->prepareAmounts($this->scannedInvoice('17.46', '120.18'));

        $this->assertSame(['12.98', '0.49', '1.04', '1.05', '1.90'], array_column($lines, 'vat'));
        $this->assertSame('89.30', $lines[0]['gross']);
        $this->assertSame('102.72', $totals['net']);
        $this->assertSame('17.46', $totals['vat']);
        $this->assertSame('120.18', $totals['gross']);
    }

    public function test_preserves_vat_rounded_on_each_invoice_line(): void
    {
        [$lines, $totals] = $this->prepareAmounts($this->scannedInvoice('17.45', '120.17'));

        $this->assertSame('12.97', $lines[0]['vat']);
        $this->assertSame('120.17', $totals['gross']);
    }

    public function test_reconciles_an_overrounding_without_changing_vat_exempt_lines(): void
    {
        $taxableLine = ['name' => 'Artikal', 'quantity' => '1', 'unitPrice' => '0.04', 'vatPct' => '17'];
        $exemptLine = array_replace($taxableLine, ['vatPct' => '0']);

        [$lines, $totals] = $this->prepareAmounts([
            'net' => '0.16', 'vat' => '0.02', 'total' => '0.18',
            'lines' => [$taxableLine, $exemptLine, $taxableLine, $taxableLine],
        ]);

        $this->assertSame(['0.00', '0.00', '0.01', '0.01'], array_column($lines, 'vat'));
        $this->assertSame('0.18', $totals['gross']);
    }

    public function test_feal_document_discount_reduces_the_scanned_subtotal_and_transfer_amounts(): void
    {
        $lines = array_map(static fn ($price) => [
            'name' => 'Artikal', 'quantity' => '1', 'unitPrice' => $price, 'lineNet' => $price,
            'vatPct' => '17', 'discountPct' => '0',
        ], ['1000.00', '739.65']);
        $draft = [
            'currency' => 'KM', 'net' => '1478.70', 'vat' => '251.38', 'total' => '1730.08',
            'additionalDiscountPct' => '15.00', 'additionalDiscountAmount' => '260.95', 'lines' => $lines,
        ];

        $history = InvoiceAmountCalculation::historyTotals($draft);
        $this->assertSame(1478.70, $history['expectedNet']);
        $this->assertSame(1730.08, $history['expectedTotal']);

        [$lines, $totals] = $this->prepareAmounts($draft);
        $this->assertSame(['150.00', '110.95'], array_column($lines, 'discount'));
        $this->assertSame(['15.000000', '15.000000'], array_column($lines, 'additionalDiscountRate'));
        $this->assertSame(['850.00', '628.70'], array_column($lines, 'net'));
        $this->assertSame('1478.70', $totals['net']);
        $this->assertSame('251.38', $totals['vat']);
        $this->assertSame('1730.08', $totals['gross']);
    }

    public function test_applies_additional_percent_after_the_item_rebate(): void
    {
        [$lines, $totals] = $this->prepareAmounts([
            'net' => '76.00', 'vat' => '12.92', 'total' => '88.92', 'additionalDiscountPct' => '5',
            'lines' => [['name' => 'Artikal', 'quantity' => '1', 'unitPrice' => '100', 'vatPct' => '17', 'discountPct' => '20']],
        ]);

        $this->assertSame('24.000000000000', $lines[0]['discountRate']);
        $this->assertSame('20.000000', $lines[0]['lineDiscountRate']);
        $this->assertSame('5.000000', $lines[0]['additionalDiscountRate']);
        $this->assertSame('88.92', $totals['gross']);
    }

    /** @dataProvider invalidTotals */
    public function test_rejects_totals_that_neither_rounding_method_produces(array $header): void
    {
        $this->expectException(ValidationException::class);

        $this->prepareAmounts(array_replace($this->scannedInvoice('17.46', '120.18'), $header));
    }

    public function invalidTotals(): array
    {
        return [
            'unexplained VAT' => [['vat' => '17.47', 'total' => '120.19']],
            'incorrect subtotal' => [['net' => '102.73', 'total' => '120.19']],
            'inconsistent total' => [['total' => '120.17']],
        ];
    }

    private function scannedInvoice(string $vat, string $total): array
    {
        $lines = [];
        foreach ([['6', '15.9'], ['2', '1.8'], ['1', '7.649'], ['1', '7.75'], ['1', '14']] as [$quantity, $price]) {
            $lines[] = [
                'name' => 'Artikal', 'quantity' => $quantity, 'unitPrice' => $price,
                'vatPct' => '17', 'discountPct' => '20',
            ];
        }

        return ['net' => '102.72', 'vat' => $vat, 'total' => $total, 'lines' => $lines];
    }

    private function prepareAmounts(array $draft): array
    {
        $transfer = $this->app->make(PantheonExpenseTransfer::class);
        return (new ReflectionMethod($transfer, 'prepareAmounts'))->invoke($transfer, $draft);
    }
}
