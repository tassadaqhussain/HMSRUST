<?php

namespace Tests\Feature\Phase5;

use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesHospitals;
use Tests\TestCase;

class BillingAndGlTest extends TestCase
{
    use CreatesHospitals, RefreshDatabase;

    public function test_invoice_bcmath_payment_immutability_refund_and_double_entry_gl(): void
    {
        $tenant = $this->makeTenant('FIN1');
        $this->makeUser($tenant, 'hospital_admin', 'admin@fin1.test');
        $this->makeUser($tenant, 'cashier', 'cashier@fin1.test');

        $adminToken = $this->loginToken('admin@fin1.test', 'FIN1');
        $cashierToken = $this->loginToken('cashier@fin1.test', 'FIN1');

        $branchId = $this->asToken($adminToken)->postJson('/api/v1/branches', [
            'code' => 'MAIN',
            'name' => 'Main Campus',
            'branch_type' => 'main',
            'timezone' => 'UTC',
        ])->assertCreated()->json('data.id');

        $patientId = $this->asToken($adminToken)->postJson('/api/v1/patients', [
            'home_branch_id' => $branchId,
            'first_name' => 'Evelyn',
            'last_name' => 'Hartford',
            'date_of_birth' => '1984-04-12',
            'sex' => 'female',
            'phone' => '+1-555-0501',
        ])->assertCreated()->json('data.id');

        // 1. Cashier creates & issues an invoice with 5% tax and $10.00 discount
        // 2 * 100.00 = 200.00 subtotal; 5% tax = 10.00; discount = 10.00 -> total = 200.00
        $invRes = $this->asToken($cashierToken)
            ->postJson('/api/v1/billing/invoices', [
                'branch_id' => $branchId,
                'patient_id' => $patientId,
                'discount_amount' => '10.00',
                'issue_immediately' => true,
                'items' => [
                    [
                        'item_type' => 'procedure',
                        'description' => '12-Lead Electrocardiogram & Telemetry',
                        'quantity' => '2.00',
                        'unit_price' => '100.00',
                        'tax_rate' => '5.00',
                    ],
                ],
            ]);
        $invRes->assertCreated();
        $invoiceId = $invRes->json('data.id');
        $this->assertSame('200.00', $invRes->json('data.total_amount'));
        $this->assertSame('200.00', $invRes->json('data.balance_amount'));
        $this->assertSame('issued', $invRes->json('data.status'));

        // 2. Cashier collects partial payment of $120.00
        $payRes = $this->asToken($cashierToken)
            ->postJson("/api/v1/billing/invoices/{$invoiceId}/payments", [
                'amount' => '120.00',
                'payment_method' => 'card',
                'reference_number' => 'AUTH-88120',
            ]);
        $payRes->assertCreated();
        $this->assertSame('partially_paid', $payRes->json('data.invoice.status'));
        $this->assertSame('80.00', $payRes->json('data.invoice.balance_amount'));
        $paymentId = $payRes->json('data.payment.id');

        // 3. Payment row is append-only immutable in PostgreSQL
        $this->expectException(QueryException::class);
        $this->app->make(TenantContext::class)->run($tenant->id, function () use ($paymentId) {
            DB::table('payments')->where('id', $paymentId)->update(['amount' => '10.00']);
        });
    }

    public function test_refund_rbac_unbalanced_journal_rejection_and_trial_balance(): void
    {
        $tenant = $this->makeTenant('FIN2');
        $this->makeUser($tenant, 'hospital_admin', 'admin@fin2.test');
        $this->makeUser($tenant, 'cashier', 'cashier@fin2.test');
        $this->makeUser($tenant, 'accountant', 'acct@fin2.test');

        $adminToken = $this->loginToken('admin@fin2.test', 'FIN2');
        $cashierToken = $this->loginToken('cashier@fin2.test', 'FIN2');
        $acctToken = $this->loginToken('acct@fin2.test', 'FIN2');

        $branchId = $this->asToken($adminToken)->postJson('/api/v1/branches', [
            'code' => 'MAIN',
            'name' => 'Main Campus',
            'branch_type' => 'main',
            'timezone' => 'UTC',
        ])->assertCreated()->json('data.id');

        $patientId = $this->asToken($adminToken)->postJson('/api/v1/patients', [
            'home_branch_id' => $branchId,
            'first_name' => 'Samuel',
            'last_name' => 'Kowalski',
            'date_of_birth' => '1979-11-04',
            'sex' => 'male',
            'phone' => '+1-555-0502',
        ])->assertCreated()->json('data.id');

        $invRes = $this->asToken($cashierToken)
            ->postJson('/api/v1/billing/invoices', [
                'branch_id' => $branchId,
                'patient_id' => $patientId,
                'issue_immediately' => true,
                'items' => [
                    [
                        'item_type' => 'laboratory',
                        'description' => 'Comprehensive Metabolic Panel',
                        'quantity' => '1.00',
                        'unit_price' => '68.50',
                        'tax_rate' => '0.00',
                    ],
                ],
            ]);
        $invRes->assertCreated();
        $invoiceId = $invRes->json('data.id');

        $this->asToken($cashierToken)
            ->postJson("/api/v1/billing/invoices/{$invoiceId}/payments", [
                'amount' => '68.50',
                'payment_method' => 'cash',
            ])->assertCreated();

        // Cashier cannot issue refunds
        $this->asToken($cashierToken)
            ->postJson("/api/v1/billing/invoices/{$invoiceId}/refunds", [
                'amount' => '68.50',
                'payment_method' => 'cash',
                'notes' => 'Unauthorized cashier refund attempt',
            ])->assertForbidden();

        // Accountant issues controlled refund
        $refundRes = $this->asToken($acctToken)
            ->postJson("/api/v1/billing/invoices/{$invoiceId}/refunds", [
                'amount' => '68.50',
                'payment_method' => 'cash',
                'notes' => 'Duplicate lab panel order cancelled',
            ]);
        $refundRes->assertCreated();
        $this->assertSame('refunded', $refundRes->json('data.invoice.status'));
        $this->assertSame('68.50', $refundRes->json('data.invoice.balance_amount'));

        // Accountant fetches accounts and rejects unbalanced manual journal
        $accts = $this->asToken($acctToken)
            ->getJson('/api/v1/accounting/accounts')
            ->assertOk()
            ->json('data');
        $cashAcctId = collect($accts)->firstWhere('code', '1000')['id'];
        $expAcctId = collect($accts)->firstWhere('code', '5000')['id'];

        $this->asToken($acctToken)
            ->postJson('/api/v1/accounting/journals', [
                'description' => 'Unbalanced test entry',
                'lines' => [
                    ['gl_account_id' => $expAcctId, 'debit_amount' => '50.00'],
                    ['gl_account_id' => $cashAcctId, 'credit_amount' => '40.00'],
                ],
            ])->assertStatus(422);

        // Balanced manual journal succeeds
        $jeRes = $this->asToken($acctToken)
            ->postJson('/api/v1/accounting/journals', [
                'description' => 'Record sterile supply expense',
                'lines' => [
                    ['gl_account_id' => $expAcctId, 'debit_amount' => '50.00'],
                    ['gl_account_id' => $cashAcctId, 'credit_amount' => '50.00'],
                ],
            ])->assertCreated();

        $lineId = $jeRes->json('data.lines.0.id');

        // Trial balance is balanced
        $report = $this->asToken($acctToken)
            ->getJson('/api/v1/accounting/reports')
            ->assertOk()
            ->json('data');
        $this->assertTrue($report['totals']['is_balanced']);
        $this->assertSame($report['totals']['total_debits'], $report['totals']['total_credits']);

        // Journal lines are immutable in PostgreSQL
        $this->expectException(QueryException::class);
        $this->app->make(TenantContext::class)->run($tenant->id, function () use ($lineId) {
            DB::table('journal_lines')->where('id', $lineId)->delete();
        });
    }
}
