<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\GlAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\AccountingService;
use App\Modules\Audit\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AccountingController extends Controller
{
    public function accounts(AccountingService $accounting): JsonResponse
    {
        Gate::authorize('accounting.coa.view');
        $accounting->ensureSystemAccounts();

        return response()->json([
            'data' => GlAccount::orderBy('code')->get(),
        ]);
    }

    public function storeAccount(Request $request, AuditService $audit): JsonResponse
    {
        Gate::authorize('accounting.coa.manage');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:24', 'regex:/^[A-Z0-9_-]+$/'],
            'name' => ['required', 'string', 'max:160'],
            'account_type' => ['required', Rule::in(['asset', 'liability', 'equity', 'revenue', 'expense'])],
            'normal_balance' => ['required', Rule::in(['debit', 'credit'])],
        ]);

        $account = GlAccount::create($data);
        $audit->record('accounting.account_created', 'gl_account', $account->id, ['code' => $account->code]);

        return response()->json(['data' => $account], 201);
    }

    public function journals(Request $request): JsonResponse
    {
        Gate::authorize('accounting.journals.view');

        $rows = JournalEntry::with('lines')
            ->orderByDesc('posted_at')
            ->paginate((int) min(100, max(1, (int) $request->query('per_page', 25))));

        return response()->json([
            'data' => $rows->getCollection()->values(),
            'current_page' => $rows->currentPage(),
            'per_page' => $rows->perPage(),
            'total' => $rows->total(),
            'last_page' => $rows->lastPage(),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
                'last_page' => $rows->lastPage(),
            ],
        ]);
    }

    public function postManualJournal(Request $request, AccountingService $accounting): JsonResponse
    {
        Gate::authorize('accounting.journals.post');
        $data = $request->validate([
            'branch_id' => ['nullable', 'uuid'],
            'entry_date' => ['nullable', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'min:3', 'max:300'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.gl_account_id' => ['required', 'uuid'],
            'lines.*.debit_amount' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'lines.*.credit_amount' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'lines.*.memo' => ['nullable', 'string', 'max:240'],
        ]);

        $entry = $accounting->postEntry(
            'manual',
            $data['description'],
            $data['lines'],
            $data['branch_id'] ?? null,
            null,
            $data['entry_date'] ?? null
        );

        return response()->json(['data' => $entry], 201);
    }

    public function reports(AccountingService $accounting): JsonResponse
    {
        Gate::authorize('accounting.reports.view');
        $accounting->ensureSystemAccounts();

        return response()->json([
            'data' => $accounting->financialReports(),
        ]);
    }
}
