<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Services\AccountingService;
use App\Modules\Audit\Services\AuditService;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceItem;
use App\Modules\Billing\Models\Payment;
use App\Modules\HospitalAdmin\Models\ServiceCatalogItem;
use App\Modules\HospitalAdmin\Services\NumberingSequenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class BillingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('billing.invoices.view');
        $status = $request->query('status');

        $rows = Invoice::with([
            'patient:id,patient_code,mrn,first_name,last_name',
            'branch:id,code,name',
            'items',
            'payments',
        ])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('created_at')
            ->paginate((int) min(100, max(1, (int) $request->query('per_page', 25))));

        return response()->json([
            'data' => $rows->getCollection()->map(fn (Invoice $inv) => [
                'id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'branch_id' => $inv->branch_id,
                'branch_name' => $inv->branch?->name,
                'patient_id' => $inv->patient_id,
                'patient_code' => $inv->patient?->patient_code,
                'patient_name' => trim(($inv->patient?->first_name ?? '').' '.($inv->patient?->last_name ?? '')),
                'status' => $inv->status,
                'currency' => $inv->currency,
                'subtotal_amount' => number_format((float) $inv->subtotal_amount, 2, '.', ''),
                'discount_amount' => number_format((float) $inv->discount_amount, 2, '.', ''),
                'tax_amount' => number_format((float) $inv->tax_amount, 2, '.', ''),
                'total_amount' => number_format((float) $inv->total_amount, 2, '.', ''),
                'paid_amount' => number_format((float) $inv->paid_amount, 2, '.', ''),
                'balance_amount' => number_format((float) $inv->balance_amount, 2, '.', ''),
                'issued_at' => $inv->issued_at?->toIso8601String(),
                'due_date' => $inv->due_date?->format('Y-m-d'),
                'notes' => $inv->notes,
                'items' => $inv->items,
                'payments' => $inv->payments,
                'created_at' => $inv->created_at?->toIso8601String(),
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

    public function store(
        Request $request,
        NumberingSequenceService $sequences,
        AccountingService $accounting,
        AuditService $audit,
    ): JsonResponse {
        Gate::authorize('billing.invoices.manage');
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'patient_id' => ['required', 'uuid'],
            'encounter_id' => ['nullable', 'uuid'],
            'admission_id' => ['nullable', 'uuid'],
            'discount_amount' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'issue_immediately' => ['boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.service_catalog_item_id' => ['nullable', 'uuid'],
            'items.*.item_type' => ['required', Rule::in(['consultation', 'procedure', 'laboratory', 'radiology', 'pharmacy', 'room', 'blood_bank', 'package', 'other'])],
            'items.*.description' => ['required', 'string', 'max:240'],
            'items.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'items.*.unit_price' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'items.*.tax_rate' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
        ]);

        $invoice = DB::transaction(function () use ($data, $sequences, $accounting, $audit) {
            $subtotal = '0.00';
            $totalTax = '0.00';
            $computedItems = [];

            foreach ($data['items'] as $item) {
                $qty = number_format((float) $item['quantity'], 2, '.', '');
                $unitPrice = number_format((float) $item['unit_price'], 2, '.', '');
                $taxRate = number_format((float) ($item['tax_rate'] ?? 0), 2, '.', '');

                if (! empty($item['service_catalog_item_id'])) {
                    ServiceCatalogItem::findOrFail($item['service_catalog_item_id']);
                }

                $lineBase = bcmul($qty, $unitPrice, 2);
                $lineTax = bcmul($lineBase, bcdiv($taxRate, '100', 4), 2);
                $lineTotal = bcadd($lineBase, $lineTax, 2);

                $subtotal = bcadd($subtotal, $lineBase, 2);
                $totalTax = bcadd($totalTax, $lineTax, 2);

                $computedItems[] = [
                    'service_catalog_item_id' => $item['service_catalog_item_id'] ?? null,
                    'item_type' => $item['item_type'],
                    'description' => $item['description'],
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'tax_rate' => $taxRate,
                    'tax_amount' => $lineTax,
                    'line_total' => $lineTotal,
                ];
            }

            $discount = number_format((float) ($data['discount_amount'] ?? 0), 2, '.', '');
            abort_if(bccomp($discount, $subtotal, 2) > 0, 422, 'Discount cannot exceed invoice subtotal.');

            $netSubtotal = bcsub($subtotal, $discount, 2);
            $total = bcadd($netSubtotal, $totalTax, 2);
            $issue = (bool) ($data['issue_immediately'] ?? true);
            $now = now('UTC');

            $number = $sequences->nextCode('invoice', $data['branch_id'], 'INV-', 6);
            $inv = Invoice::create([
                'branch_id' => $data['branch_id'],
                'patient_id' => $data['patient_id'],
                'encounter_id' => $data['encounter_id'] ?? null,
                'admission_id' => $data['admission_id'] ?? null,
                'invoice_number' => $number,
                'status' => $issue ? 'issued' : 'draft',
                'currency' => 'USD',
                'subtotal_amount' => $subtotal,
                'discount_amount' => $discount,
                'tax_amount' => $totalTax,
                'total_amount' => $total,
                'paid_amount' => '0.00',
                'balance_amount' => $total,
                'issued_at' => $issue ? $now : null,
                'due_date' => $data['due_date'] ?? $now->addDays(14)->toDateString(),
                'notes' => $data['notes'] ?? null,
                'created_by' => Auth::id(),
            ]);

            foreach ($computedItems as $ci) {
                InvoiceItem::create([
                    'invoice_id' => $inv->id,
                    ...$ci,
                ]);
            }

            if ($issue && bccomp($total, '0.00', 2) > 0) {
                $accounting->ensureSystemAccounts();
                $lines = [
                    ['account_code' => '1100', 'debit_amount' => $total, 'memo' => "Invoice {$number} receivable"],
                    ['account_code' => '4000', 'credit_amount' => $netSubtotal, 'memo' => "Invoice {$number} clinical revenue"],
                ];
                if (bccomp($totalTax, '0.00', 2) > 0) {
                    $lines[] = ['account_code' => '2100', 'credit_amount' => $totalTax, 'memo' => "Invoice {$number} tax payable"];
                }
                $accounting->postEntry('invoice_issued', "Issued patient invoice {$number}", $lines, $data['branch_id'], $inv->id);
            }

            $audit->record('billing.invoice_created', 'invoice', $inv->id, [
                'invoice_number' => $number,
                'total_amount' => $total,
                'status' => $inv->status,
            ]);

            return $inv->load(['items', 'payments', 'patient']);
        });

        return response()->json(['data' => $invoice], 201);
    }

    public function collectPayment(
        Request $request,
        Invoice $invoice,
        NumberingSequenceService $sequences,
        AccountingService $accounting,
        AuditService $audit,
    ): JsonResponse {
        Gate::authorize('billing.payments.collect');
        $data = $request->validate([
            'amount' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'payment_method' => ['required', Rule::in(['cash', 'card', 'bank_transfer', 'insurance', 'mobile_money', 'cheque'])],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:400'],
        ]);

        $result = DB::transaction(function () use ($data, $invoice, $sequences, $accounting, $audit) {
            DB::selectOne("SELECT pg_advisory_xact_lock(hashtext('invoice:' || ?))", [$invoice->id]);
            $locked = Invoice::where('id', $invoice->id)->lockForUpdate()->firstOrFail();

            abort_if(in_array($locked->status, ['draft', 'void', 'refunded'], true), 409, 'Payments can only be collected on issued invoices.');
            $amount = number_format((float) $data['amount'], 2, '.', '');
            abort_if(bccomp($amount, '0.00', 2) <= 0, 422, 'Payment amount must be positive.');
            abort_if(bccomp($amount, (string) $locked->balance_amount, 2) > 0, 422, 'Payment amount exceeds remaining invoice balance.');

            $receiptNumber = $sequences->nextCode('receipt', $locked->branch_id, 'RCP-', 6);
            $now = now('UTC');

            $payment = Payment::create([
                'branch_id' => $locked->branch_id,
                'invoice_id' => $locked->id,
                'patient_id' => $locked->patient_id,
                'receipt_number' => $receiptNumber,
                'payment_type' => 'payment',
                'payment_method' => $data['payment_method'],
                'amount' => $amount,
                'currency' => $locked->currency,
                'reference_number' => $data['reference_number'] ?? null,
                'paid_at' => $now,
                'received_by' => Auth::id(),
                'received_by_name' => Auth::user()?->name ?? 'Cashier',
                'notes' => $data['notes'] ?? null,
            ]);

            $newPaid = bcadd((string) $locked->paid_amount, $amount, 2);
            $newBalance = bcsub((string) $locked->total_amount, $newPaid, 2);
            $newStatus = bccomp($newBalance, '0.00', 2) === 0 ? 'paid' : 'partially_paid';

            $locked->forceFill([
                'paid_amount' => $newPaid,
                'balance_amount' => $newBalance,
                'status' => $newStatus,
            ])->save();

            $accounting->ensureSystemAccounts();
            $accounting->postEntry(
                'payment_received',
                "Payment {$receiptNumber} for invoice {$locked->invoice_number}",
                [
                    ['account_code' => '1000', 'debit_amount' => $amount, 'memo' => "Receipt {$receiptNumber} ({$data['payment_method']})"],
                    ['account_code' => '1100', 'credit_amount' => $amount, 'memo' => "Settlement against {$locked->invoice_number}"],
                ],
                $locked->branch_id,
                $payment->id
            );

            $audit->record('billing.payment_collected', 'payment', $payment->id, [
                'receipt_number' => $receiptNumber,
                'amount' => $amount,
                'invoice_number' => $locked->invoice_number,
            ]);

            return ['invoice' => $locked->fresh(['items', 'payments']), 'payment' => $payment];
        });

        return response()->json(['data' => $result], 201);
    }

    public function refundPayment(
        Request $request,
        Invoice $invoice,
        NumberingSequenceService $sequences,
        AccountingService $accounting,
        AuditService $audit,
    ): JsonResponse {
        Gate::authorize('billing.payments.refund');
        $data = $request->validate([
            'amount' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'payment_method' => ['required', Rule::in(['cash', 'card', 'bank_transfer', 'mobile_money', 'cheque'])],
            'notes' => ['required', 'string', 'min:3', 'max:400'],
        ]);

        $result = DB::transaction(function () use ($data, $invoice, $sequences, $accounting, $audit) {
            DB::selectOne("SELECT pg_advisory_xact_lock(hashtext('invoice:' || ?))", [$invoice->id]);
            $locked = Invoice::where('id', $invoice->id)->lockForUpdate()->firstOrFail();

            $amount = number_format((float) $data['amount'], 2, '.', '');
            abort_if(bccomp($amount, '0.00', 2) <= 0, 422, 'Refund amount must be positive.');
            abort_if(bccomp($amount, (string) $locked->paid_amount, 2) > 0, 422, 'Refund amount cannot exceed paid amount.');

            $receiptNumber = $sequences->nextCode('receipt', $locked->branch_id, 'RFD-', 6);
            $refund = Payment::create([
                'branch_id' => $locked->branch_id,
                'invoice_id' => $locked->id,
                'patient_id' => $locked->patient_id,
                'receipt_number' => $receiptNumber,
                'payment_type' => 'refund',
                'payment_method' => $data['payment_method'],
                'amount' => $amount,
                'currency' => $locked->currency,
                'paid_at' => now('UTC'),
                'received_by' => Auth::id(),
                'received_by_name' => Auth::user()?->name ?? 'Accountant',
                'notes' => $data['notes'],
            ]);

            $newPaid = bcsub((string) $locked->paid_amount, $amount, 2);
            $newBalance = bcsub((string) $locked->total_amount, $newPaid, 2);
            $newStatus = bccomp($newPaid, '0.00', 2) === 0 ? 'refunded' : 'partially_paid';

            $locked->forceFill([
                'paid_amount' => $newPaid,
                'balance_amount' => $newBalance,
                'status' => $newStatus,
            ])->save();

            $accounting->ensureSystemAccounts();
            $accounting->postEntry(
                'payment_refunded',
                "Refund {$receiptNumber} for invoice {$locked->invoice_number}",
                [
                    ['account_code' => '1100', 'debit_amount' => $amount, 'memo' => "Refund reversal {$receiptNumber}"],
                    ['account_code' => '1000', 'credit_amount' => $amount, 'memo' => "Cash/Bank refund {$receiptNumber}"],
                ],
                $locked->branch_id,
                $refund->id
            );

            $audit->record('billing.payment_refunded', 'payment', $refund->id, [
                'receipt_number' => $receiptNumber,
                'amount' => $amount,
            ]);

            return ['invoice' => $locked->fresh(['items', 'payments']), 'refund' => $refund];
        });

        return response()->json(['data' => $result], 201);
    }
}
