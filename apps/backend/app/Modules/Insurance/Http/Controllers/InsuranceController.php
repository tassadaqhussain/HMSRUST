<?php

namespace App\Modules\Insurance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Services\AccountingService;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\HospitalAdmin\Services\NumberingSequenceService;
use App\Modules\Insurance\Models\InsuranceClaim;
use App\Modules\Insurance\Models\InsurancePayer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class InsuranceController extends Controller
{
    public function payers(): JsonResponse
    {
        Gate::authorize('insurance.payers.view');

        return response()->json([
            'data' => InsurancePayer::orderBy('name')->get(),
        ]);
    }

    public function storePayer(Request $request, AuditService $audit): JsonResponse
    {
        Gate::authorize('insurance.payers.manage');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_-]+$/'],
            'name' => ['required', 'string', 'max:160'],
            'payer_type' => ['required', Rule::in(['private', 'government', 'corporate', 'tpa'])],
            'contact_email' => ['nullable', 'email', 'max:160'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'default_coverage_percent' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
        ]);

        $payer = InsurancePayer::create($data);
        $audit->record('insurance.payer_created', 'insurance_payer', $payer->id, ['code' => $payer->code]);

        return response()->json(['data' => $payer], 201);
    }

    public function claims(Request $request): JsonResponse
    {
        Gate::authorize('insurance.claims.view');
        $status = $request->query('status');

        $rows = InsuranceClaim::with([
            'payer:id,code,name,payer_type',
            'patient:id,patient_code,first_name,last_name',
            'invoice:id,invoice_number,total_amount,balance_amount,status',
        ])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('created_at')
            ->paginate((int) min(100, max(1, (int) $request->query('per_page', 25))));

        return response()->json([
            'data' => $rows->getCollection()->map(fn (InsuranceClaim $c) => [
                'id' => $c->id,
                'claim_number' => $c->claim_number,
                'branch_id' => $c->branch_id,
                'invoice_id' => $c->invoice_id,
                'invoice_number' => $c->invoice?->invoice_number,
                'patient_id' => $c->patient_id,
                'patient_code' => $c->patient?->patient_code,
                'patient_name' => trim(($c->patient?->first_name ?? '').' '.($c->patient?->last_name ?? '')),
                'payer_id' => $c->payer_id,
                'payer_name' => $c->payer?->name,
                'policy_number' => $c->policy_number,
                'status' => $c->status,
                'claimed_amount' => number_format((float) $c->claimed_amount, 2, '.', ''),
                'approved_amount' => number_format((float) $c->approved_amount, 2, '.', ''),
                'settled_amount' => number_format((float) $c->settled_amount, 2, '.', ''),
                'denial_reason' => $c->denial_reason,
                'submitted_at' => $c->submitted_at?->toIso8601String(),
                'adjudicated_at' => $c->adjudicated_at?->toIso8601String(),
                'settled_at' => $c->settled_at?->toIso8601String(),
            ])->values(),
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

    public function storeClaim(Request $request, NumberingSequenceService $sequences, AuditService $audit): JsonResponse
    {
        Gate::authorize('insurance.claims.manage');
        $data = $request->validate([
            'invoice_id' => ['required', 'uuid'],
            'payer_id' => ['required', 'uuid'],
            'policy_number' => ['required', 'string', 'max:80'],
            'claimed_amount' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $invoice = Invoice::findOrFail($data['invoice_id']);
        abort_if(in_array($invoice->status, ['draft', 'void', 'refunded'], true), 409, 'Claims require an issued invoice.');
        $claimed = number_format((float) $data['claimed_amount'], 2, '.', '');
        abort_if(bccomp($claimed, (string) $invoice->balance_amount, 2) > 0, 422, 'Claimed amount cannot exceed invoice balance.');

        InsurancePayer::findOrFail($data['payer_id']);
        $number = $sequences->nextCode('insurance_claim', $invoice->branch_id, 'CLM-', 6);

        $claim = InsuranceClaim::create([
            'branch_id' => $invoice->branch_id,
            'invoice_id' => $invoice->id,
            'patient_id' => $invoice->patient_id,
            'payer_id' => $data['payer_id'],
            'claim_number' => $number,
            'policy_number' => $data['policy_number'],
            'status' => 'submitted',
            'claimed_amount' => $claimed,
            'submitted_at' => now('UTC'),
            'submitted_by' => Auth::id(),
            'notes' => $data['notes'] ?? null,
        ]);

        $audit->record('insurance.claim_submitted', 'insurance_claim', $claim->id, ['claim_number' => $number]);

        return response()->json(['data' => $claim->load(['payer', 'invoice', 'patient'])], 201);
    }

    public function adjudicate(
        Request $request,
        InsuranceClaim $insuranceClaim,
        NumberingSequenceService $sequences,
        AccountingService $accounting,
        AuditService $audit,
    ): JsonResponse {
        Gate::authorize('insurance.claims.adjudicate');
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'partially_approved', 'denied', 'settle'])],
            'approved_amount' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'denial_reason' => ['nullable', 'string', 'max:500'],
        ]);

        return DB::transaction(function () use ($data, $insuranceClaim, $sequences, $accounting, $audit) {
            $lockedClaim = InsuranceClaim::where('id', $insuranceClaim->id)->lockForUpdate()->firstOrFail();
            $now = now('UTC');

            if ($data['decision'] === 'denied') {
                abort_if($lockedClaim->status === 'settled', 409, 'Settled claims cannot be denied.');
                $lockedClaim->forceFill([
                    'status' => 'denied',
                    'approved_amount' => '0.00',
                    'denial_reason' => $data['denial_reason'] ?? 'Coverage excluded under policy terms.',
                    'adjudicated_at' => $now,
                    'adjudicated_by' => Auth::id(),
                ])->save();
            } elseif (in_array($data['decision'], ['approved', 'partially_approved'], true)) {
                abort_if($lockedClaim->status === 'settled', 409, 'Claim is already settled.');
                $approved = number_format((float) ($data['approved_amount'] ?? $lockedClaim->claimed_amount), 2, '.', '');
                abort_if(bccomp($approved, '0.00', 2) <= 0, 422, 'Approved amount must be positive.');
                abort_if(bccomp($approved, (string) $lockedClaim->claimed_amount, 2) > 0, 422, 'Approved amount cannot exceed claimed amount.');

                $lockedClaim->forceFill([
                    'status' => $data['decision'],
                    'approved_amount' => $approved,
                    'adjudicated_at' => $now,
                    'adjudicated_by' => Auth::id(),
                ])->save();
            } elseif ($data['decision'] === 'settle') {
                abort_unless(in_array($lockedClaim->status, ['approved', 'partially_approved'], true), 409, 'Claim must be approved before settlement.');

                DB::selectOne("SELECT pg_advisory_xact_lock(hashtext('invoice:' || ?))", [$lockedClaim->invoice_id]);
                $invoice = Invoice::where('id', $lockedClaim->invoice_id)->lockForUpdate()->firstOrFail();
                $settleAmount = (string) $lockedClaim->approved_amount;
                abort_if(bccomp($settleAmount, (string) $invoice->balance_amount, 2) > 0, 409, 'Claim settlement exceeds remaining invoice balance.');

                $receiptNumber = $sequences->nextCode('receipt', $invoice->branch_id, 'INS-', 6);
                $payment = Payment::create([
                    'branch_id' => $invoice->branch_id,
                    'invoice_id' => $invoice->id,
                    'patient_id' => $invoice->patient_id,
                    'receipt_number' => $receiptNumber,
                    'payment_type' => 'payment',
                    'payment_method' => 'insurance',
                    'amount' => $settleAmount,
                    'currency' => $invoice->currency,
                    'reference_number' => $lockedClaim->claim_number,
                    'paid_at' => $now,
                    'received_by' => Auth::id(),
                    'received_by_name' => Auth::user()?->name ?? 'Insurance Officer',
                    'notes' => "Insurance claim settlement {$lockedClaim->claim_number}",
                ]);

                $newPaid = bcadd((string) $invoice->paid_amount, $settleAmount, 2);
                $newBalance = bcsub((string) $invoice->total_amount, $newPaid, 2);
                $invoice->forceFill([
                    'paid_amount' => $newPaid,
                    'balance_amount' => $newBalance,
                    'status' => bccomp($newBalance, '0.00', 2) === 0 ? 'paid' : 'partially_paid',
                ])->save();

                $lockedClaim->forceFill([
                    'status' => 'settled',
                    'settled_amount' => $settleAmount,
                    'settled_at' => $now,
                ])->save();

                $accounting->ensureSystemAccounts();
                $accounting->postEntry(
                    'claim_settled',
                    "Insurance claim {$lockedClaim->claim_number} settled",
                    [
                        ['account_code' => '1000', 'debit_amount' => $settleAmount, 'memo' => "Payer remittance {$lockedClaim->claim_number}"],
                        ['account_code' => '1100', 'credit_amount' => $settleAmount, 'memo' => "AR cleared on {$invoice->invoice_number}"],
                    ],
                    $invoice->branch_id,
                    $payment->id
                );
            }

            $audit->record("insurance.claim_{$data['decision']}", 'insurance_claim', $lockedClaim->id);

            return response()->json(['data' => $lockedClaim->fresh(['payer', 'invoice', 'patient'])]);
        });
    }
}
