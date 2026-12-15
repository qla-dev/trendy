<?php

namespace App\Services\Alkus;

use App\Services\Procurement\ProcurementCalculator;
use Dotenv\Exception\ExceptionInterface as DotenvException;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use PDO;
use RuntimeException;

class PantheonExpenseTransfer
{
    public const SCAN_NOTE_PREFIX = 'ALKUS-SCAN:';

    public function __construct(
        private PantheonInvoices $invoices,
        private ProcurementCalculator $calculator,
        private PantheonInvoiceArticles $articles,
    ) {
    }

    public function enabled(): bool
    {
        try {
            return $this->invoices->db()->getDatabaseName() === PantheonInvoices::TEST_DATABASE;
        } catch (DotenvException | RuntimeException $error) {
            report($error);
            return false;
        }
    }

    public function reviewStatus(string $requestId, ?string $supplier = null): array
    {
        $status = ['expenseTransferEnabled' => false, 'transfer' => null, 'matchedSupplier' => null];
        try {
            if ($this->enabled()) {
                $status['transfer'] = $this->findTransfer($this->database(), $requestId);
                $status['expenseTransferEnabled'] = true;
            }
        } catch (DotenvException | RuntimeException $error) {
            report($error);
        }
        try {
            $status['matchedSupplier'] = $status['transfer']['supplier'] ?? $this->invoices->matchSupplier($supplier);
        } catch (DotenvException | RuntimeException $error) {
            report($error);
        }
        return $status;
    }

    public function transfer(string $requestId, array $draft, string $username = '', ?callable $progress = null): array
    {
        abort_unless($this->enabled(), 403, 'Prijenos je dostupan samo u Alkus testnoj bazi.');
        $db = $this->database();

        $lineCount = count($draft['lines']);
        $transfer = $db->transaction(function () use ($db, $requestId, $draft, $username, $progress, $lineCount) {
            $lock = $db->selectOne(
                "DECLARE @result int; EXEC @result = sys.sp_getapplock
                @Resource = 'alkus-expense-transfer', @LockMode = 'Exclusive',
                @LockOwner = 'Transaction', @LockTimeout = 10000; SELECT @result AS result;"
            );
            if (!$lock || (int) $lock->result < 0) {
                throw new RuntimeException('Pantheon je zauzet. Pokušajte ponovo.');
            }

            if ($existing = $this->findTransfer($db, $requestId)) {
                return $existing;
            }

            $supplier = $this->invoices->matchSupplier($draft['supplier']);
            if (!$supplier) {
                $this->invalid('Odaberite dobavljača s liste aktivnih Pantheon dobavljača.');
            }

            $reference = trim($draft['reference']);
            $duplicate = $db->table('dbo.tHE_Move')->whereIn('acDocType', array_map('strval', array_keys(PantheonInvoices::TYPES)))
                ->where('acIssuer', $supplier)->where('acDoc1', $reference)->orderByDesc('acKey')
                ->first(['acKey', 'acKeyView', 'acDocType']);
            if ($duplicate) {
                return ['key' => trim($duplicate->acKey), 'number' => trim($duplicate->acKeyView),
                    'supplier' => $supplier, 'reference' => $reference, 'type' => trim($duplicate->acDocType), 'duplicate' => true];
            }

            $type = (string) $draft['documentType'];
            $receiver = $this->documentTypes($db)->get($type);
            if (!$receiver) {
                $this->invalid('Odabrani Pantheon tip dokumenta nije konfigurisan.');
            }
            if ($this->nextNumber($db, $type, $draft['date'])['key'] !== $draft['expectedKey']) {
                $this->invalid('Sljedeći Pantheon broj se promijenio. Ponovo otvori prikaz i potvrdi novi broj.');
            }
            $items = $type === '1200'
                ? array_fill(0, $lineCount, $this->catalogItems($db, ['TRO00001'])[0])
                : $this->transferItems($db, $draft['lines']);
            [$lines, $totals] = $this->prepareAmounts($draft);
            $actor = $this->writerId($db, $username);

            $key = $this->createHeader($db, $type, $supplier, $receiver, $reference, $draft['date'], $actor);
            if ($key !== $draft['expectedKey']) {
                $this->invalid('Pantheon je dodijelio drugačiji broj. Ponovo otvori prikaz i potvrdi novi broj.');
            }
            $header = $db->table('dbo.tHE_Move')->where('acKey', $key);
            $move = (clone $header)->first(['anQId', 'acCurrency', 'anFXRate', 'acVerifyStatus', 'acPosted']);
            if (!$move || trim($move->acCurrency) !== 'KM' || (float) $move->anFXRate !== 1.0
                || trim($move->acVerifyStatus) !== 'N' || trim($move->acPosted) !== 'F') {
                throw new RuntimeException('Pantheon nije kreirao neproknjižen i nepotvrđen dokument u KM.');
            }

            $discount = '0';
            foreach ($lines as $index => $line) {
                $this->insertLine($db, $items[$index], (int) $move->anQId, $key, $index + 1, $line, $actor);
                $discount = bcadd($discount, $line['discount'], 2);
                if ($progress && $index + 1 < $lineCount) {
                    $progress($index + 1, $lineCount);
                }
            }

            $update = [
                'acInternalNote' => $this->marker($requestId),
                'acDoc1' => $reference,
                'anValue' => $totals['net'], 'anCurrValue' => $totals['net'],
                'anDiscount' => $discount, 'anRebate' => $discount,
                'anVATIn' => $totals['vat'], 'anForPay' => $totals['gross'],
            ];
            // Supplier payment due date ("dospijeće valute"); keep the Pantheon default when unset.
            if (!empty($draft['dueDate'])) {
                $update['adDateDue'] = $draft['dueDate'];
            }
            $header->update($update);
            if (trim((string) $header->value('acDoc1')) !== $reference) {
                throw new RuntimeException('Pantheon nije sačuvao broj fakture u referenci.');
            }

            return $this->findTransfer($db, $requestId) ?? throw new RuntimeException('Pantheon nije potvrdio prijenos.');
        });

        if ($progress && empty($transfer['duplicate'])) {
            $progress($lineCount, $lineCount);
        }
        return $transfer;
    }

    public function preview(string $date): array
    {
        abort_unless($this->enabled(), 403, 'Prijenos je dostupan samo u Alkus testnoj bazi.');
        $db = $this->database();
        $receivers = $this->documentTypes($db);
        $options = [];
        foreach (PantheonInvoices::TYPES as $type => $label) {
            if ($receiver = $receivers->get($type)) {
                $options[] = ['type' => (string) $type, 'label' => $label, 'receiver' => $receiver]
                    + $this->nextNumber($db, (string) $type, $date);
            }
        }
        return $options;
    }

    private function documentTypes(Connection $db): Collection
    {
        return $db->table('dbo.tPA_SetDocType')->whereIn('acDocType', array_map('strval', array_keys(PantheonInvoices::TYPES)))
            ->where('acSetOf', 'F')->where('acType', 'P')->pluck('acReceiver', 'acDocType')
            ->map(fn ($receiver) => trim((string) $receiver));
    }

    private function nextNumber(Connection $db, string $type, string $date): array
    {
        $preview = $db->selectOne(
            'SET NOCOUNT ON;
            DECLARE @key varchar(13), @date datetime = CONVERT(datetime, ?, 112);
            EXEC dbo.pHE_MoveGetNewKey ?, @date, @key OUTPUT;
            SELECT TOP 1 @key AS [key], formatted.acFormatedKey AS number FROM dbo.tPA_SysParam AS s
            CROSS APPLY dbo.fPA_FormatKeys(@key, s.anDocKeyLenYear, s.anDocKeyLenDocType, s.anDocKeyLenNumber) AS formatted',
            [str_replace('-', '', $date), $type],
        );
        if (empty($preview->key) || empty($preview->number)) {
            throw new RuntimeException('Pantheon nije vratio sljedeći broj dokumenta.');
        }
        return ['key' => trim($preview->key), 'number' => trim($preview->number)];
    }

    private function transferItems(Connection $db, array $lines): array
    {
        $catalog = $this->articles->check($lines, $db);
        if ($catalog['missing']) {
            $this->invalid('Upiši nedostajuće artikle prije prijenosa.');
        }

        return $this->catalogItems($db, $catalog['codes']);
    }

    private function catalogItems(Connection $db, array $codes): array
    {
        $items = $db->table('dbo.tHE_SetItem as item')
            ->leftJoin('dbo.tHE_SetTax as tax', 'tax.acVATCode', '=', 'item.acVATCode')
            ->whereIn('item.acIdent', array_unique($codes))
            ->get(['item.anQId', 'item.acIdent', 'item.acName', 'item.acUM', 'item.acVATCode', 'tax.anVAT'])
            ->keyBy(fn ($item) => trim($item->acIdent));

        return array_map(function ($code) use ($items) {
            $item = $items->get($code);
            if (!$item || $item->anVAT === null) {
                $this->invalid('Pantheon artikal '.$code.' ili njegov PDV profil nije dostupan.');
            }
            return $item;
        }, $codes);
    }

    private function database(): Connection
    {
        $db = $this->invoices->db();
        if ($db->selectOne('SELECT DB_NAME() AS database_name')->database_name !== PantheonInvoices::TEST_DATABASE) {
            throw new RuntimeException('Pantheon konekcija nije spojena na Alkus testnu bazu.');
        }

        return $db;
    }

    private function writerId(Connection $db, string $username): int
    {
        $username = mb_strtolower(trim($username));
        if ($username === '') {
            return 0;
        }
        $matches = $db->table('dbo.tPA_User')->where('acActive', 'T')
            ->whereRaw('LOWER(LTRIM(RTRIM(acUserId))) = ?', [$username])->limit(2)->pluck('anUserId');

        return $matches->count() === 1 ? (int) $matches->first() : 0;
    }

    private function findTransfer(Connection $db, string $requestId): ?array
    {
        $row = $db->table('dbo.tHE_Move')->whereIn('acDocType', array_map('strval', array_keys(PantheonInvoices::TYPES)))
            ->where('acInternalNote', $this->marker($requestId))->first(['acKey', 'acKeyView', 'acIssuer', 'acDocType']);

        return $row ? ['key' => trim($row->acKey), 'number' => trim($row->acKeyView), 'supplier' => trim($row->acIssuer),
            'type' => trim($row->acDocType)] : null;
    }

    private function marker(string $requestId): string
    {
        return self::SCAN_NOTE_PREFIX.$requestId;
    }

    private function prepareAmounts(array $draft): array
    {
        $lines = $this->prepareLines($draft);
        $totals = $this->calculator->totals($lines);
        $lines = $this->applyAdditionalDiscount($lines, $totals['net'], $draft);
        $totals = $this->calculator->totals($lines);
        $invoiceVat = (string) $draft['vat'];

        if (bccomp($invoiceVat, $totals['vat'], 2) !== 0) {
            $lines = $this->reconcileInvoiceVat($lines, $totals['vat'], $invoiceVat);
            $totals = $this->calculator->totals($lines);
        }

        foreach (['net' => 'net', 'vat' => 'vat', 'total' => 'gross'] as $field => $amount) {
            if (bccomp((string) $draft[$field], $totals[$amount], 2) !== 0) {
                $this->invalid('Osnovica, PDV i iznos za plaćanje moraju odgovarati izračunu stavki.');
            }
        }

        return [$lines, $totals];
    }

    private function applyAdditionalDiscount(array $lines, string $subtotal, array $draft): array
    {
        try {
            $rate = isset($draft['additionalDiscountPct']) ? $this->calculator->decimal($draft['additionalDiscountPct']) : null;
            $amount = isset($draft['additionalDiscountAmount'])
                ? bcadd($this->calculator->decimal($draft['additionalDiscountAmount']), '0.005', 2)
                : null;
        } catch (InvalidArgumentException $error) {
            $this->invalid('Dodatni rabat: '.$error->getMessage());
        }
        $fromRate = $rate === null ? null : bcadd(bcdiv(bcmul($subtotal, $rate, 10), '100', 10), '0.005', 2);
        $discount = $amount ?? $fromRate ?? '0.00';

        if (bccomp($discount, $subtotal, 2) > 0) {
            $this->invalid('Dodatni rabat ne može biti veći od zbira stavki.');
        }
        if (bccomp($discount, '0', 2) === 0) {
            return $lines;
        }

        if ($rate === null || $discount !== $fromRate) {
            $rate = bcdiv(bcmul($discount, '100', 12), $subtotal, 12);
        }
        $runningNet = $allocated = '0.00';
        foreach ($lines as &$line) {
            // Round cumulative shares so the distributed cents add up to the document discount.
            $runningNet = bcadd($runningNet, $line['net'], 2);
            $share = bcadd(bcdiv(bcmul($discount, $runningNet, 12), $subtotal, 12), '0.005', 2);
            $lineDiscount = bcsub($share, $allocated, 2);
            $allocated = $share;
            $line['lineDiscountRate'] = $line['discountRate'];
            $line['additionalDiscountRate'] = $rate;
            $remainingRate = bcmul(bcsub('100', $line['discountRate'], 12), bcsub('100', $rate, 12), 12);
            $line['discountRate'] = bcsub('100', bcdiv($remainingRate, '100', 12), 12);
            $line['discount'] = bcadd($line['discount'], $lineDiscount, 2);
            $line['net'] = bcsub($line['net'], $lineDiscount, 2);
            $line['vat'] = bcadd(bcdiv(bcmul($line['net'], $line['vatRate'], 10), '100', 10), '0.005', 2);
            $line['gross'] = bcadd($line['net'], $line['vat'], 2);
        }
        unset($line);

        return $lines;
    }

    private function reconcileInvoiceVat(array $lines, string $lineVat, string $invoiceVat): array
    {
        $unroundedVat = '0';
        $remainders = [];
        foreach ($lines as $index => $line) {
            $exactVat = bcdiv(bcmul($line['net'], $line['vatRate'], 8), '100', 10);
            $unroundedVat = bcadd($unroundedVat, $exactVat, 10);
            $remainders[$index] = bcsub($exactVat, $line['vat'], 10);
        }

        // The supported rates are 17% and 0%, so the sum before rounding is the VAT on the taxable subtotal.
        if (bccomp($invoiceVat, bcadd($unroundedVat, '0.005', 2), 2) !== 0) {
            return $lines;
        }

        $difference = bcsub(bcadd($invoiceVat, '0', 2), $lineVat, 2);
        $direction = bccomp($difference, '0', 2);
        $cent = $direction > 0 ? '0.01' : '-0.01';
        uasort($remainders, fn (string $left, string $right) => $direction * bccomp($right, $left, 10));

        // Apply each cent to the eligible line whose stored VAT is furthest from its unrounded value.
        foreach ($remainders as $index => $remainder) {
            if ($difference === '0.00' || bccomp($remainder, '0', 10) !== $direction) {
                break;
            }

            $lines[$index]['vat'] = bcadd($lines[$index]['vat'], $cent, 2);
            $lines[$index]['gross'] = bcadd($lines[$index]['net'], $lines[$index]['vat'], 2);
            $difference = bcsub($difference, $cent, 2);
        }

        return $lines;
    }

    private function prepareLines(array $draft): array
    {
        $lines = [];
        foreach ($draft['lines'] as $index => $line) {
            try {
                $calculated = $this->calculator->line($line['quantity'], $line['unitPrice'], $line['vatPct'], $line['discountPct'] ?? '0');
            } catch (InvalidArgumentException $error) {
                $this->invalid('Stavka '.($index + 1).': '.$error->getMessage());
            }
            $rate = match ($calculated['vatRate']) {
                '17.000000' => 'P1',
                '0.000000' => 'NN',
                default => $this->invalid('Prijenos podržava PDV od 17% i 0%.'),
            };
            $lines[] = $calculated + ['description' => $line['name'], 'taxCode' => $rate];
        }

        return $lines;
    }

    private function createHeader(Connection $db, string $type, string $supplier, string $receiver, string $reference, string $date, int $actor): string
    {
        $statement = $db->getPdo()->prepare("
            SET NOCOUNT ON;
            DECLARE @key varchar(13), @status varchar(2), @error varchar(1024);
            EXEC dbo.pHE_MoveCreAll @cDocType=?, @cIssuer=?, @cReceiver=?, @dDate=?, @nUserId=?,
                @cDept='', @cKey=@key OUTPUT, @cStatus=@status OUTPUT, @cError=@error OUTPUT,
                @p_cDoc1=?, @p_dDateDoc1=?;
            SELECT @key AS document_key, @status AS status, @error AS error;
        ");
        $date = str_replace('-', '', $date);
        $statement->execute([$type, $supplier, $receiver, $date, $actor, $reference, $date]);
        $result = null;
        do {
            if ($statement->columnCount()) {
                foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    if (array_key_exists('document_key', $row)) {
                        $result = $row;
                    }
                }
            }
        } while ($statement->nextRowset());

        if (trim($result['status'] ?? '') !== 'T' || empty($result['document_key'])) {
            $this->invalid('Pantheon nije kreirao dokument: '.($result['error'] ?? 'bez potvrde'));
        }

        return trim($result['document_key']);
    }

    private function insertLine(Connection $db, object $item, int $moveId, string $key, int $position, array $line, int $actor): void
    {
        $now = now();
        $db->table('dbo.tHE_MoveItem')->insert([
            'acKey' => $key, 'anNo' => $position, 'anMoveQId' => $moveId,
            'acIdent' => trim($item->acIdent), 'anIdentQId' => $item->anQId, 'acName' => $item->acName,
            'acUM' => $item->acUM, 'acUMConverted' => $item->acUM, 'acNote' => $line['description'],
            'anQty' => $line['quantity'], 'anQtyConverted' => $line['quantity'],
            'anPrice' => $line['price'], 'anPriceCurrency' => $line['price'],
            'anStockPrice' => bcdiv($line['net'], $line['quantity'], 12),
            'anRebate' => $line['discountRate'], 'anRebate1' => $line['lineDiscountRate'] ?? $line['discountRate'],
            'anRebate2' => $line['additionalDiscountRate'] ?? '0',
            'acVATCode' => $item->acVATCode, 'anVAT' => $item->anVAT,
            'acVATCodeTR' => $line['taxCode'], 'anVATIn' => $line['vatRate'],
            'anPVValue' => $line['base'], 'anPVDiscount' => $line['discount'],
            'anPVOCValue' => $line['base'], 'anPVOCDiscount' => $line['discount'],
            'anPVOCStockValue' => $line['net'], 'anPVOCVATBase' => $line['net'], 'anPVOCForPay' => $line['gross'],
            'anPVOCIncVAT' => $line['vat'], 'anPVOCBeatShare' => $line['vat'],
            'anPVOCVATBaseWoExc' => $line['net'], 'anPVOCForPayWoExc' => $line['gross'],
            'anPVOCIncVATWoExc' => $line['vat'], 'anPVOCBeatShareWoExc' => $line['vat'],
            'adTimeIns' => $now, 'adTimeChg' => $now, 'anUserIns' => $actor, 'anUserChg' => $actor,
        ]);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['draft' => $message]);
    }
}
