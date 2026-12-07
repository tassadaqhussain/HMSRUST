<?php

namespace App\Modules\HospitalAdmin\Services;

use App\Modules\HospitalAdmin\Models\NumberingSequence;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class NumberingSequenceService
{
    public function __construct(private TenantContext $ctx) {}

    public function nextCode(
        string $entityType,
        ?string $branchId = null,
        string $defaultPrefix = 'ID-',
        int $defaultPadding = 6,
    ): string {
        return $this->nextWithSequence($entityType, $branchId, $defaultPrefix, $defaultPadding)['generated_code'];
    }

    /**
     * @return array{generated_code: string, sequence: NumberingSequence}
     */
    public function nextWithSequence(
        string $entityType,
        ?string $branchId = null,
        string $defaultPrefix = 'ID-',
        int $defaultPadding = 6,
    ): array {
        $tenantId = $this->ctx->tenantId();

        return DB::transaction(function () use ($tenantId, $entityType, $branchId, $defaultPrefix, $defaultPadding) {
            DB::selectOne(
                "SELECT pg_advisory_xact_lock(hashtext('seq:' || ? || ':' || ?))",
                [(string) $tenantId, $entityType]
            );

            $seq = NumberingSequence::where('entity_type', $entityType)
                ->where(fn ($q) => $branchId ? $q->where('branch_id', $branchId) : $q->whereNull('branch_id'))
                ->lockForUpdate()
                ->first();

            if (! $seq && $branchId !== null) {
                $seq = NumberingSequence::where('entity_type', $entityType)
                    ->whereNull('branch_id')
                    ->lockForUpdate()
                    ->first();
            }

            if (! $seq) {
                $seq = NumberingSequence::create([
                    'branch_id' => null,
                    'entity_type' => $entityType,
                    'prefix' => $defaultPrefix,
                    'current_value' => 0,
                    'padding_length' => $defaultPadding,
                    'reset_policy' => 'never',
                ]);
                $seq = NumberingSequence::where('id', $seq->id)->lockForUpdate()->firstOrFail();
            }

            $now = now('UTC');
            $shouldReset = false;
            if ($seq->last_reset_at !== null) {
                if ($seq->reset_policy === 'yearly' && $seq->last_reset_at->year !== $now->year) {
                    $shouldReset = true;
                } elseif ($seq->reset_policy === 'monthly' && $seq->last_reset_at->format('Y-m') !== $now->format('Y-m')) {
                    $shouldReset = true;
                }
            }

            $nextVal = $shouldReset ? 1 : ($seq->current_value + 1);
            $seq->forceFill([
                'current_value' => $nextVal,
                'last_reset_at' => $seq->last_reset_at ?? $now,
            ])->save();

            return [
                'generated_code' => $seq->formatCode($nextVal),
                'sequence' => $seq,
            ];
        });
    }

    public function nextForSequence(NumberingSequence $sequence): array
    {
        return DB::transaction(function () use ($sequence) {
            $locked = NumberingSequence::where('id', $sequence->id)->lockForUpdate()->firstOrFail();
            $nextVal = $locked->current_value + 1;
            $locked->forceFill([
                'current_value' => $nextVal,
                'last_reset_at' => $locked->last_reset_at ?? now('UTC'),
            ])->save();

            return [
                'generated_code' => $locked->formatCode($nextVal),
                'sequence' => $locked,
            ];
        });
    }
}
