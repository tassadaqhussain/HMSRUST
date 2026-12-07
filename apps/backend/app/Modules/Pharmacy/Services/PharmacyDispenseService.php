<?php

namespace App\Modules\Pharmacy\Services;

use App\Modules\Audit\Services\AuditService;
use App\Modules\HospitalAdmin\Services\NumberingSequenceService;
use App\Modules\Pharmacy\Models\Medication;
use App\Modules\Pharmacy\Models\MedicationBatch;
use App\Modules\Pharmacy\Models\PharmacyDispense;
use App\Modules\Pharmacy\Models\Prescription;
use App\Modules\Pharmacy\Models\PrescriptionItem;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PharmacyDispenseService
{
    public function __construct(
        private NumberingSequenceService $sequences,
        private AuditService $audit,
    ) {}

    /**
     * FEFO (First-Expired, First-Out) dispensing with row-level batch locking and exact bcmath totals.
     *
     * @return list<PharmacyDispense>
     */
    public function dispense(Prescription $prescription, string $itemId, int $quantity, ?string $notes = null): array
    {
        abort_if($quantity <= 0, 422, 'Dispense quantity must be greater than zero.');

        return DB::transaction(function () use ($prescription, $itemId, $quantity, $notes) {
            DB::selectOne("SELECT pg_advisory_xact_lock(hashtext('rx:' || ?))", [$prescription->id]);
            $rx = Prescription::where('id', $prescription->id)->lockForUpdate()->firstOrFail();

            abort_unless(in_array($rx->status, ['signed', 'partially_dispensed'], true), 409, 'Only signed prescriptions can be dispensed.');

            $item = PrescriptionItem::where('prescription_id', $rx->id)->where('id', $itemId)->lockForUpdate()->firstOrFail();
            $remaining = $item->quantity_prescribed - $item->quantity_dispensed;
            abort_if($quantity > $remaining, 422, "Requested quantity ({$quantity}) exceeds remaining prescribed quantity ({$remaining}).");

            $medication = Medication::findOrFail($item->medication_id);
            $today = now('UTC')->toDateString();

            $batches = MedicationBatch::where('branch_id', $rx->branch_id)
                ->where('medication_id', $medication->id)
                ->where('is_active', true)
                ->whereDate('expiry_date', '>=', $today)
                ->where('quantity_available', '>', 0)
                ->orderBy('expiry_date')
                ->orderBy('received_at')
                ->lockForUpdate()
                ->get();

            $totalAvailable = $batches->sum('quantity_available');
            abort_if($totalAvailable < $quantity, 409, "Insufficient non-expired FEFO stock for {$medication->generic_name} (available: {$totalAvailable}, requested: {$quantity}).");

            $toDispense = $quantity;
            $dispenses = [];
            $now = now('UTC');
            $unitPrice = number_format((float) $medication->unit_price, 2, '.', '');

            foreach ($batches as $batch) {
                if ($toDispense <= 0) {
                    break;
                }
                $take = min($toDispense, $batch->quantity_available);
                $batch->forceFill(['quantity_available' => $batch->quantity_available - $take])->save();

                $dispenseNumber = $this->sequences->nextCode('dispense', $rx->branch_id, 'DSP-', 6);
                $totalAmount = bcmul($unitPrice, (string) $take, 2);

                $dispenses[] = PharmacyDispense::create([
                    'branch_id' => $rx->branch_id,
                    'prescription_id' => $rx->id,
                    'prescription_item_id' => $item->id,
                    'medication_batch_id' => $batch->id,
                    'patient_id' => $rx->patient_id,
                    'dispense_number' => $dispenseNumber,
                    'quantity_dispensed' => $take,
                    'unit_price' => $unitPrice,
                    'total_amount' => $totalAmount,
                    'currency' => $medication->currency,
                    'dispensed_by' => Auth::id(),
                    'dispensed_by_name' => Auth::user()?->name ?? 'Pharmacist',
                    'dispensed_at' => $now,
                    'notes' => $notes,
                ]);

                $toDispense -= $take;
            }

            $item->forceFill(['quantity_dispensed' => $item->quantity_dispensed + $quantity])->save();

            $allDone = PrescriptionItem::where('prescription_id', $rx->id)
                ->whereColumn('quantity_dispensed', '<', 'quantity_prescribed')
                ->doesntExist();

            $rx->forceFill(['status' => $allDone ? 'dispensed' : 'partially_dispensed'])->save();

            $this->audit->record('pharmacy.fefo_dispensed', 'prescription', $rx->id, [
                'item_id' => $item->id,
                'quantity' => $quantity,
                'batches_used' => count($dispenses),
            ]);

            return $dispenses;
        });
    }
}
