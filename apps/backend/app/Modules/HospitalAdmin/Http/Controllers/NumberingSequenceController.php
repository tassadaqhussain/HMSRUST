<?php

namespace App\Modules\HospitalAdmin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditService;
use App\Modules\HospitalAdmin\Models\Branch;
use App\Modules\HospitalAdmin\Models\NumberingSequence;
use App\Modules\HospitalAdmin\Services\NumberingSequenceService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class NumberingSequenceController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('hospital.sequences.view');
        $rows = NumberingSequence::orderBy('entity_type')->get()->map(fn (NumberingSequence $s) => [
            'id' => $s->id,
            'tenant_id' => $s->tenant_id,
            'branch_id' => $s->branch_id,
            'entity_type' => $s->entity_type,
            'prefix' => $s->prefix,
            'suffix' => $s->suffix,
            'current_value' => $s->current_value,
            'padding_length' => $s->padding_length,
            'reset_policy' => $s->reset_policy,
            'preview' => $s->formatCode($s->current_value + 1),
        ]);

        return response()->json(['data' => $rows]);
    }

    public function store(Request $request, TenantContext $ctx, AuditService $audit): JsonResponse
    {
        Gate::authorize('hospital.sequences.manage');
        $tenantId = $ctx->tenantId();
        $data = $request->validate([
            'branch_id' => ['nullable', 'uuid'],
            'entity_type' => ['required', 'string', 'max:40'],
            'prefix' => ['required', 'string', 'max:16'],
            'suffix' => ['nullable', 'string', 'max:16'],
            'padding_length' => ['required', 'integer', 'between:3,12'],
            'reset_policy' => ['required', Rule::in(['never', 'yearly', 'monthly'])],
        ]);
        if (! empty($data['branch_id'])) {
            Branch::findOrFail($data['branch_id']);
        }

        $seq = NumberingSequence::updateOrCreate(
            [
                'tenant_id' => $tenantId,
                'branch_id' => $data['branch_id'] ?? null,
                'entity_type' => $data['entity_type'],
            ],
            [
                'prefix' => $data['prefix'],
                'suffix' => $data['suffix'] ?? null,
                'padding_length' => $data['padding_length'],
                'reset_policy' => $data['reset_policy'],
            ]
        );

        $audit->record('hospital.sequence_saved', 'numbering_sequence', $seq->id, ['entity_type' => $seq->entity_type]);

        return response()->json(['data' => array_merge($seq->toArray(), ['preview' => $seq->formatCode($seq->current_value + 1)])], 201);
    }

    public function next(NumberingSequence $numberingSequence, NumberingSequenceService $sequences, AuditService $audit): JsonResponse
    {
        Gate::authorize('hospital.sequences.manage');
        $res = $sequences->nextForSequence($numberingSequence);
        $locked = $res['sequence'];

        $audit->record('hospital.sequence_generated', 'numbering_sequence', $locked->id, [
            'entity_type' => $locked->entity_type,
            'current_value' => $locked->current_value,
        ]);

        return response()->json([
            'data' => [
                'generated_code' => $res['generated_code'],
                'sequence' => array_merge($locked->toArray(), ['preview' => $locked->formatCode($locked->current_value + 1)]),
            ],
        ]);
    }
}
