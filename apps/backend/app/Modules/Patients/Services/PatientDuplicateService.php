<?php

namespace App\Modules\Patients\Services;

use App\Modules\Patients\Models\Patient;
use Illuminate\Support\Collection;

class PatientDuplicateService
{
    /**
     * @param  array{first_name?:string,last_name?:string,date_of_birth?:string,phone?:string,national_id_number?:string|null}  $input
     * @return Collection<int, array{patient: Patient, score: int, reasons: list<string>}>
     */
    public function findMatches(array $input, ?string $excludePatientId = null): Collection
    {
        $candidates = Patient::query()
            ->where('status', '!=', 'merged')
            ->when($excludePatientId, fn ($q) => $q->where('id', '!=', $excludePatientId))
            ->where(function ($q) use ($input) {
                if (! empty($input['phone'])) {
                    $q->orWhere('phone', $input['phone']);
                }
                if (! empty($input['national_id_number'])) {
                    $q->orWhere('national_id_number', $input['national_id_number']);
                }
                if (! empty($input['date_of_birth'])) {
                    $q->orWhereDate('date_of_birth', $input['date_of_birth']);
                }
            })
            ->limit(25)
            ->get();

        $inFirst = strtolower(trim($input['first_name'] ?? ''));
        $inLast = strtolower(trim($input['last_name'] ?? ''));

        return $candidates
            ->map(function (Patient $p) use ($input, $inFirst, $inLast) {
                $score = 0;
                $reasons = [];

                if (! empty($input['national_id_number']) && $p->national_id_number === $input['national_id_number']) {
                    $score += 60;
                    $reasons[] = 'Matching national ID';
                }
                if (! empty($input['phone']) && $p->phone === $input['phone']) {
                    $score += 35;
                    $reasons[] = 'Matching primary phone';
                }
                if (! empty($input['date_of_birth']) && $p->date_of_birth?->format('Y-m-d') === $input['date_of_birth']) {
                    $score += 25;
                    $reasons[] = 'Matching date of birth';
                }
                if ($inFirst !== '' && $inLast !== '') {
                    if (strtolower($p->first_name) === $inFirst && strtolower($p->last_name) === $inLast) {
                        $score += 35;
                        $reasons[] = 'Exact full name match';
                    } elseif (strtolower($p->last_name) === $inLast) {
                        $score += 10;
                        $reasons[] = 'Matching last name';
                    }
                }

                return [
                    'patient' => $p,
                    'score' => min(100, $score),
                    'reasons' => $reasons,
                ];
            })
            ->filter(fn ($m) => $m['score'] >= 35)
            ->sortByDesc('score')
            ->values();
    }
}
