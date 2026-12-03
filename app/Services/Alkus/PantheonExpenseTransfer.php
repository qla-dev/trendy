<?php

namespace App\Services\Alkus;

use App\Services\Procurement\ProcurementCalculator;
use Dotenv\Exception\ExceptionInterface as DotenvException;
use Illuminate\Database\Connection;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use PDO;
use RuntimeException;

class PantheonExpenseTransfer
{
    public const SCAN_NOTE_PREFIX = 'ALKUS-SCAN:';
    private const TYPE = '1200';
    private const ITEM = 'TRO00001';

    public function __construct(
        private PantheonInvoices $invoices,
        private ProcurementCalculator $calculator,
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

    public function reviewStatus(string $requestId): array
    {
        try {
            if ($this->enabled()) {
                return ['expenseTransferEnabled' => true, 'transfer' => $this->findTransfer($this->database(), $requestId)];
            }
        } catch (RuntimeException $error) {
            report($error);
        }

        return ['expenseTransferEnabled' => false, 'transfer' => null];
    }

    public function transfer(string $requestId, array $draft, string $username = ''): array
    {
        abort_unless($this->enabled(), 403, 'Prijenos je dostupan samo u Alkus testnoj bazi.');
        $db = $this->database();

        return $db->transaction(function () use ($db, $requestId, $draft, $username) {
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

            $supplier = $db->table('dbo.tHE_SetSubj')->where('acSubject', $draft['supplier'])
                ->where('acSupplier', 'T')->where('acActive', 'T')->value('acSubject');
            if (!$supplier) {
                $this->invalid('Unesite tačan naziv aktivnog Pantheon dobavljača.');
            }

            $reference = trim($draft['reference']);
            if ($db->table('dbo.tHE_Move')->whereIn('acDocType', array_keys(PantheonInvoices::TYPES))
                ->where('acIssuer', $supplier)->where('acDoc1', $reference)->exists()) {
                $this->invalid('Faktura s ovim brojem već postoji za tog dobavljača u Pantheonu.');
            }

            $lines = $this->prepareLines($draft);
            $totals = $this->calculator->totals($lines);
            foreach (['net' => 'net', 'vat' => 'vat', 'total' => 'gross'] as $field => $amount) {
                if (bccomp((string) $draft[$field], $totals[$amount], 2) !== 0) {
                    $this->invalid('Osnovica, PDV i iznos za plaćanje moraju odgovarati izračunu stavki.');
                }
            }

            $receiver = $db->table('dbo.tPA_SetDocType')->where('acDocType', self::TYPE)
                ->where('acSetOf', 'F')->where('acType', 'P')->value('acReceiver');
            $item = $db->table('dbo.tHE_SetItem')->where('acIdent', self::ITEM)
                ->first(['anQId', 'acIdent', 'acName', 'acUM', 'acVATCode']);
            if (!$receiver || !$item) {
                $this->invalid('Pantheon testni tip dokumenta 1200 ili artikal TRO00001 nije konfigurisan.');
            }
            $actor = $this->writerId($db, $username);

            $key = $this->createHeader($db, $supplier, $receiver, $reference, $draft['date'], $actor);
            $header = $db->table('dbo.tHE_Move')->where('acKey', $key);
            $move = (clone $header)->first(['anQId', 'acCurrency', 'anFXRate', 'acVerifyStatus']);
            if (!$move || trim($move->acCurrency) !== 'KM' || (float) $move->anFXRate !== 1.0
                || trim($move->acVerifyStatus) !== 'N') {
                throw new RuntimeException('Pantheon nije kreirao nepotvrđeni dokument u KM.');
            }

            $discount = '0';
            foreach ($lines as $index => $line) {
                $this->insertLine($db, $item, (int) $move->anQId, $key, $index + 1, $line, $actor);
                $discount = bcadd($discount, $line['discount'], 2);
            }

            $header->update([
                'acInternalNote' => $this->marker($requestId),
                'acDoc1' => $reference,
                'anValue' => $totals['net'], 'anCurrValue' => $totals['net'],
                'anDiscount' => $discount, 'anRebate' => $discount,
                'anVATIn' => $totals['vat'], 'anForPay' => $totals['gross'],
            ]);
            if (trim((string) $header->value('acDoc1')) !== $reference) {
                throw new RuntimeException('Pantheon nije sačuvao broj fakture u referenci.');
            }

            return $this->findTransfer($db, $requestId) ?? throw new RuntimeException('Pantheon nije potvrdio prijenos.');
        });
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
        $row = $db->table('dbo.tHE_Move')->where('acDocType', self::TYPE)
            ->where('acInternalNote', $this->marker($requestId))->first(['acKey', 'acKeyView']);

        return $row ? ['key' => trim($row->acKey), 'number' => trim($row->acKeyView)] : null;
    }

    private function marker(string $requestId): string
    {
        return self::SCAN_NOTE_PREFIX.$requestId;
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

    private function createHeader(Connection $db, string $supplier, string $receiver, string $reference, string $date, int $actor): string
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
        $statement->execute([self::TYPE, $supplier, $receiver, $date, $actor, $reference, $date]);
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
            'acIdent' => $item->acIdent, 'anIdentQId' => $item->anQId, 'acName' => $item->acName,
            'acUM' => $item->acUM, 'acUMConverted' => $item->acUM, 'acNote' => $line['description'],
            'anQty' => $line['quantity'], 'anQtyConverted' => $line['quantity'],
            'anPrice' => $line['price'], 'anPriceCurrency' => $line['price'],
            'anStockPrice' => bcdiv($line['net'], $line['quantity'], 12),
            'anRebate' => $line['discountRate'], 'anRebate1' => $line['discountRate'],
            'acVATCode' => $item->acVATCode, 'anVAT' => '17',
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
