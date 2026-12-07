<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\GlAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalLine;
use App\Modules\Audit\Services\AuditService;
use App\Modules\HospitalAdmin\Services\NumberingSequenceService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AccountingService
{
    public function __construct(
        private NumberingSequenceService $sequences,
        private AuditService $audit,
    ) {}

    /**
     * Ensure standard Chart of Accounts exists for the current tenant.
     *
     * @return array<string, GlAccount>
     */
    public function ensureSystemAccounts(): array
    {
        $defaults = [
            ['code' => '1000', 'name' => 'Cash & Bank Clearing', 'account_type' => 'asset', 'normal_balance' => 'debit'],
            ['code' => '1100', 'name' => 'Patient & Insurance Accounts Receivable', 'account_type' => 'asset', 'normal_balance' => 'debit'],
            ['code' => '2100', 'name' => 'Healthcare Tax Payable', 'account_type' => 'liability', 'normal_balance' => 'credit'],
            ['code' => '3000', 'name' => 'Retained Operating Surplus', 'account_type' => 'equity', 'normal_balance' => 'credit'],
            ['code' => '4000', 'name' => 'Clinical & Diagnostic Revenue', 'account_type' => 'revenue', 'normal_balance' => 'credit'],
            ['code' => '5000', 'name' => 'Medical Supplies & Pharmacy COGS', 'account_type' => 'expense', 'normal_balance' => 'debit'],
        ];

        $map = [];
        foreach ($defaults as $item) {
            $map[$item['code']] = GlAccount::firstOrCreate(
                ['code' => $item['code']],
                [...$item, 'is_system' => true, 'is_active' => true]
            );
        }

        return $map;
    }

    /**
     * Post a balanced double-entry journal entry.
     *
     * @param  array<int, array{account_code?: string, gl_account_id?: string, debit_amount?: string|int|float, credit_amount?: string|int|float, memo?: string|null}>  $lines
     */
    public function postEntry(
        string $sourceType,
        string $description,
        array $lines,
        ?string $branchId = null,
        ?string $sourceId = null,
        ?string $entryDate = null,
        ?string $reversedEntryId = null,
    ): JournalEntry {
        abort_if(count($lines) < 2, 422, 'Double-entry journal requires at least two lines.');

        return DB::transaction(function () use ($sourceType, $description, $lines, $branchId, $sourceId, $entryDate, $reversedEntryId) {
            $totalDebit = '0.00';
            $totalCredit = '0.00';
            $resolved = [];

            foreach ($lines as $line) {
                $debit = number_format((float) ($line['debit_amount'] ?? 0), 2, '.', '');
                $credit = number_format((float) ($line['credit_amount'] ?? 0), 2, '.', '');

                abort_if(bccomp($debit, '0.00', 2) < 0 || bccomp($credit, '0.00', 2) < 0, 422, 'Journal line amounts cannot be negative.');
                abort_if(bccomp($debit, '0.00', 2) > 0 && bccomp($credit, '0.00', 2) > 0, 422, 'A journal line cannot have both debit and credit.');
                abort_if(bccomp($debit, '0.00', 2) === 0 && bccomp($credit, '0.00', 2) === 0, 422, 'Journal line amount must be greater than zero.');

                $account = ! empty($line['gl_account_id'])
                    ? GlAccount::findOrFail($line['gl_account_id'])
                    : GlAccount::where('code', $line['account_code'] ?? '')->firstOrFail();

                $totalDebit = bcadd($totalDebit, $debit, 2);
                $totalCredit = bcadd($totalCredit, $credit, 2);

                $resolved[] = [
                    'gl_account_id' => $account->id,
                    'debit_amount' => $debit,
                    'credit_amount' => $credit,
                    'memo' => $line['memo'] ?? null,
                ];
            }

            abort_if(bccomp($totalDebit, $totalCredit, 2) !== 0, 422, "Unbalanced journal entry: debits ({$totalDebit}) must equal credits ({$totalCredit}).");
            abort_if(bccomp($totalDebit, '0.00', 2) <= 0, 422, 'Journal entry total must be positive.');

            $number = $this->sequences->nextCode('journal_entry', $branchId, 'JE-', 6);
            $now = now('UTC');

            $entry = JournalEntry::create([
                'branch_id' => $branchId,
                'entry_number' => $number,
                'entry_date' => $entryDate ?? $now->toDateString(),
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'description' => $description,
                'status' => 'posted',
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'posted_by' => Auth::id() ?? '00000000-0000-0000-0000-000000000000',
                'posted_by_name' => Auth::user()?->name ?? 'System Ledger',
                'posted_at' => $now,
                'reversed_entry_id' => $reversedEntryId,
            ]);

            foreach ($resolved as $row) {
                JournalLine::create([
                    'journal_entry_id' => $entry->id,
                    ...$row,
                ]);
            }

            $this->audit->record('accounting.journal_posted', 'journal_entry', $entry->id, [
                'entry_number' => $number,
                'total_debit' => $totalDebit,
                'source_type' => $sourceType,
            ]);

            return $entry->load('lines');
        });
    }

    /**
     * Compute Trial Balance and Income Statement summary using bcmath.
     */
    public function financialReports(): array
    {
        $accounts = GlAccount::orderBy('code')->get();
        $aggregates = JournalLine::query()
            ->selectRaw('gl_account_id, COALESCE(SUM(debit_amount), 0) AS sum_debit, COALESCE(SUM(credit_amount), 0) AS sum_credit')
            ->groupBy('gl_account_id')
            ->get()
            ->keyBy('gl_account_id');

        $trialBalance = [];
        $totalDebits = '0.00';
        $totalCredits = '0.00';
        $totalRevenue = '0.00';
        $totalExpenses = '0.00';
        $totalAssets = '0.00';
        $totalLiabilities = '0.00';
        $totalEquity = '0.00';

        foreach ($accounts as $acct) {
            $agg = $aggregates->get($acct->id);
            $dr = number_format((float) ($agg?->sum_debit ?? 0), 2, '.', '');
            $cr = number_format((float) ($agg?->sum_credit ?? 0), 2, '.', '');

            $net = $acct->normal_balance === 'debit'
                ? bcsub($dr, $cr, 2)
                : bcsub($cr, $dr, 2);

            $totalDebits = bcadd($totalDebits, $dr, 2);
            $totalCredits = bcadd($totalCredits, $cr, 2);

            if ($acct->account_type === 'revenue') {
                $totalRevenue = bcadd($totalRevenue, $net, 2);
            } elseif ($acct->account_type === 'expense') {
                $totalExpenses = bcadd($totalExpenses, $net, 2);
            } elseif ($acct->account_type === 'asset') {
                $totalAssets = bcadd($totalAssets, $net, 2);
            } elseif ($acct->account_type === 'liability') {
                $totalLiabilities = bcadd($totalLiabilities, $net, 2);
            } elseif ($acct->account_type === 'equity') {
                $totalEquity = bcadd($totalEquity, $net, 2);
            }

            $trialBalance[] = [
                'id' => $acct->id,
                'code' => $acct->code,
                'name' => $acct->name,
                'account_type' => $acct->account_type,
                'normal_balance' => $acct->normal_balance,
                'debit_total' => $dr,
                'credit_total' => $cr,
                'net_balance' => $net,
            ];
        }

        $netIncome = bcsub($totalRevenue, $totalExpenses, 2);

        return [
            'trial_balance' => $trialBalance,
            'totals' => [
                'total_debits' => $totalDebits,
                'total_credits' => $totalCredits,
                'is_balanced' => bccomp($totalDebits, $totalCredits, 2) === 0,
            ],
            'income_statement' => [
                'total_revenue' => $totalRevenue,
                'total_expenses' => $totalExpenses,
                'net_income' => $netIncome,
            ],
            'balance_sheet' => [
                'total_assets' => $totalAssets,
                'total_liabilities' => $totalLiabilities,
                'total_equity' => bcadd($totalEquity, $netIncome, 2),
            ],
        ];
    }
}
