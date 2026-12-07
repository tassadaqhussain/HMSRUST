<?php

namespace Tests\Feature\Phase5;

use App\Modules\Billing\Models\Invoice;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHospitals;
use Tests\TestCase;

class InsuranceClaimsTest extends TestCase
{
    use CreatesHospitals, RefreshDatabase;

    public function test_insurance_claim_adjudication_and_settlement_posts_payment_and_gl(): void
    {
        $tenant = $this->makeTenant('INS1');
        $this->makeUser($tenant, 'hospital_admin', 'admin@ins1.test');
        $this->makeUser($tenant, 'cashier', 'cashier@ins1.test');
        $this->makeUser($tenant, 'insurance_officer', 'ins@ins1.test');
        $this->makeUser($tenant, 'accountant', 'acct@ins1.test');
        $this->makeUser($tenant, 'receptionist', 'rec@ins1.test');

        $adminToken = $this->loginToken('admin@ins1.test', 'INS1');
        $cashierToken = $this->loginToken('cashier@ins1.test', 'INS1');
        $insToken = $this->loginToken('ins@ins1.test', 'INS1');
        $acctToken = $this->loginToken('acct@ins1.test', 'INS1');
        $receptionToken = $this->loginToken('rec@ins1.test', 'INS1');

        $branchId = $this->asToken($adminToken)->postJson('/api/v1/branches', [
            'code' => 'MAIN',
            'name' => 'Main Campus',
            'branch_type' => 'main',
            'timezone' => 'UTC',
        ])->assertCreated()->json('data.id');

        $patientId = $this->asToken($adminToken)->postJson('/api/v1/patients', [
            'home_branch_id' => $branchId,
            'first_name' => 'Nadia',
            'last_name' => 'Al-Mansoor',
            'date_of_birth' => '1991-08-22',
            'sex' => 'female',
            'phone' => '+1-555-0503',
        ])->assertCreated()->json('data.id');

        $invoiceId = $this->asToken($cashierToken)->postJson('/api/v1/billing/invoices', [
            'branch_id' => $branchId,
            'patient_id' => $patientId,
            'issue_immediately' => true,
            'items' => [
                [
                    'item_type' => 'consultation',
                    'description' => 'Cardiology Consultation',
                    'quantity' => '1.00',
                    'unit_price' => '270.00',
                    'tax_rate' => '0.00',
                ],
            ],
        ])->assertCreated()->json('data.id');

        $payerId = $this->asToken($insToken)->postJson('/api/v1/insurance/payers', [
            'code' => 'BCBS-01',
            'name' => 'BlueCross Synthetic',
            'payer_type' => 'private',
            'default_coverage_percent' => '80.00',
        ])->assertCreated()->json('data.id');

        $claimId = $this->asToken($insToken)->postJson('/api/v1/insurance/claims', [
            'invoice_id' => $invoiceId,
            'payer_id' => $payerId,
            'policy_number' => 'POL-88912',
            'claimed_amount' => '200.00',
        ])->assertCreated()->json('data.id');

        // Receptionist is denied insurance adjudication & billing mutations
        $this->asToken($receptionToken)
            ->postJson("/api/v1/insurance/claims/{$claimId}/adjudicate", [
                'decision' => 'approved',
                'approved_amount' => '200.00',
            ])->assertForbidden();

        // Cannot settle before approval
        $this->asToken($insToken)
            ->postJson("/api/v1/insurance/claims/{$claimId}/adjudicate", [
                'decision' => 'settle',
            ])->assertStatus(409);

        // Approve & settle claim
        $this->asToken($insToken)
            ->postJson("/api/v1/insurance/claims/{$claimId}/adjudicate", [
                'decision' => 'approved',
                'approved_amount' => '200.00',
            ])->assertOk()->assertJsonPath('data.status', 'approved');

        $this->asToken($insToken)
            ->postJson("/api/v1/insurance/claims/{$claimId}/adjudicate", [
                'decision' => 'settle',
            ])->assertOk()->assertJsonPath('data.status', 'settled');

        $inv = $this->app->make(TenantContext::class)->run($tenant->id, fn () => Invoice::findOrFail($invoiceId));
        $this->assertSame('partially_paid', $inv->status);
        $this->assertSame('200.00', (string) $inv->paid_amount);
        $this->assertSame('70.00', (string) $inv->balance_amount);

        // Trial Balance remains balanced after settlement GL posting
        $report = $this->asToken($acctToken)
            ->getJson('/api/v1/accounting/reports')
            ->assertOk()
            ->json('data');
        $this->assertTrue($report['totals']['is_balanced']);
    }
}
