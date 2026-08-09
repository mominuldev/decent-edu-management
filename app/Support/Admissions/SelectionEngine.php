<?php

namespace App\Support\Admissions;

use App\Models\Admissions\AdmissionApplication;
use App\Models\Admissions\AdmissionApplicationMark;
use App\Models\Admissions\AdmissionExamSubject;
use App\Models\Admissions\AdmissionYear;
use App\Models\Admissions\Quota;
use Illuminate\Support\Facades\DB;

/**
 * Ranks a drive's applicants and fills its seats.
 *
 * Quota seats are allocated first, each quota up to its own capacity, and applicants a quota
 * could not fit fall back into the general merit pool rather than being discarded — a quota is
 * a reservation, not a cap on that applicant's chances. Remaining seats then go to the pool in
 * rank order; whoever is left becomes `waiting`, in rank order, so a withdrawal can be filled
 * from the top of the list.
 *
 * Only pending/selected/waiting/rejected applications are touched. Anyone already `admitted`
 * has a Student record and is left exactly as they are.
 */
class SelectionEngine
{
    public function __construct(private readonly int $branchId) {}

    /**
     * @return array{selected: int, waiting: int, rejected: int, seats: int|null, method: string, seed: int|null}
     */
    public function run(AdmissionYear $year, ?int $seed = null): array
    {
        $applications = AdmissionApplication::where('admission_year_id', $year->id)
            ->whereIn('status', ['pending', 'selected', 'waiting', 'rejected'])
            ->get();

        abort_if($applications->isEmpty(), 422, 'This drive has no applications to rank.');

        $ranked = match ($year->selection_method) {
            'examination' => $this->rankByExam($year, $applications),
            'fcfs' => $this->rankByApplicationOrder($applications),
            'lottery' => $this->rankByLottery($applications, $seed ??= $this->newSeed()),
            default => abort(422, "Unknown selection method: {$year->selection_method}"),
        };

        $admittedCount = AdmissionApplication::where('admission_year_id', $year->id)
            ->where('status', 'admitted')->count();

        // Seats already consumed by applicants converted in an earlier run.
        $seats = $year->total_seats === null ? null : max(0, $year->total_seats - $admittedCount);

        $selectedIds = $this->allocate($ranked, $seats);

        $selected = $waiting = 0;

        DB::transaction(function () use ($ranked, $selectedIds, $year, $seed, &$selected, &$waiting) {
            foreach ($ranked as $position => $row) {
                $isSelected = isset($selectedIds[$row['id']]);

                AdmissionApplication::whereKey($row['id'])->update([
                    'score' => $row['score'],
                    'status' => $isSelected ? 'selected' : 'waiting',
                    'remarks' => 'Rank '.($position + 1),
                ]);

                $isSelected ? $selected++ : $waiting++;
            }

            $year->update(['lottery_seed' => $seed, 'selected_at' => now()]);
        });

        return [
            'selected' => $selected,
            'waiting' => $waiting,
            'rejected' => 0,
            'seats' => $seats,
            'method' => $year->selection_method,
            'seed' => $seed,
        ];
    }

    /**
     * Weighted entrance marks. Each paper contributes
     * (obtained / total) x weight_percent, so papers on different scales combine fairly.
     * An applicant with no marks recorded scores zero and sinks to the bottom rather than
     * being excluded — a no-show is a result, not missing data.
     */
    private function rankByExam(AdmissionYear $year, $applications): array
    {
        $papers = AdmissionExamSubject::where('admission_year_id', $year->id)->get()->keyBy('id');

        abort_if(
            $papers->isEmpty(),
            422,
            'This drive selects by examination but has no entrance papers configured.',
        );

        $totalWeight = round((float) $papers->sum('weight_percent'), 2);
        abort_if(
            abs($totalWeight - 100) > 0.01,
            422,
            "Entrance paper weights total {$totalWeight}% — they must total exactly 100% before selection can run.",
        );

        $marks = AdmissionApplicationMark::whereIn('admission_application_id', $applications->pluck('id'))
            ->get()
            ->groupBy('admission_application_id');

        $rows = $applications->map(function (AdmissionApplication $a) use ($marks, $papers) {
            $score = 0.0;

            foreach ($marks->get($a->id, collect()) as $mark) {
                $paper = $papers->get($mark->admission_exam_subject_id);
                if ($paper === null || (float) $paper->total_marks <= 0) {
                    continue;
                }

                $score += ((float) $mark->obtained / (float) $paper->total_marks) * (float) $paper->weight_percent;
            }

            return ['id' => $a->id, 'quota_id' => $a->quota_id, 'score' => round($score, 2), 'tie' => $a->id];
        })->all();

        // Highest score first; the application id breaks ties so a re-run is deterministic.
        usort($rows, fn ($a, $b) => [$b['score'], $a['tie']] <=> [$a['score'], $b['tie']]);

        return $rows;
    }

    private function rankByApplicationOrder($applications): array
    {
        $rows = $applications->map(fn (AdmissionApplication $a) => [
            'id' => $a->id,
            'quota_id' => $a->quota_id,
            'score' => null,
            'tie' => $a->id,
        ])->all();

        // applied_at is a date, so the id decides order within a day — which is the order
        // the applications were actually entered.
        usort($rows, fn ($a, $b) => $a['tie'] <=> $b['tie']);

        return $rows;
    }

    /**
     * Seeded shuffle. The seed is stored on the drive, so the same draw can be reproduced and
     * defended if a parent disputes it.
     */
    private function rankByLottery($applications, int $seed): array
    {
        $rows = $applications->map(fn (AdmissionApplication $a) => [
            'id' => $a->id,
            'quota_id' => $a->quota_id,
            'score' => null,
            'tie' => $a->id,
        ])->all();

        mt_srand($seed);
        // Sort by a deterministic draw value rather than shuffle(), so the ordering depends
        // only on the seed and the application ids — not on the order rows arrived from the DB.
        $draw = [];
        foreach ($rows as $row) {
            mt_srand($seed + $row['id']);
            $draw[$row['id']] = mt_rand();
        }

        usort($rows, fn ($a, $b) => [$draw[$a['id']], $a['tie']] <=> [$draw[$b['id']], $b['tie']]);

        return $rows;
    }

    /**
     * Fill quota reservations first, then the general seats, in rank order.
     *
     * Reserved seats are carved out of the drive's total rather than added on top: with 100
     * seats and a 10-seat quota, 10 are held for that quota and 90 are open. A reservation is
     * only held to the extent it is actually claimed, so an under-subscribed quota releases
     * its unused seats back to the general pool instead of leaving them empty.
     *
     * An applicant whose quota is full still competes for a general seat — a quota improves
     * your chances, it never costs you the ones you already had.
     *
     * @return array<int, true> Selected application ids, keyed for O(1) lookup.
     */
    private function allocate(array $ranked, ?int $seats): array
    {
        $quotaCapacity = Quota::where('status', true)
            ->whereNotNull('capacity')
            ->pluck('capacity', 'id')
            ->map(fn ($c) => (int) $c)
            ->all();

        // How many reserved seats each quota will actually use = min(capacity, applicants).
        $demand = [];
        foreach ($ranked as $row) {
            if ($row['quota_id'] !== null && isset($quotaCapacity[$row['quota_id']])) {
                $demand[$row['quota_id']] = ($demand[$row['quota_id']] ?? 0) + 1;
            }
        }

        $reserved = [];
        foreach ($demand as $quotaId => $count) {
            $reserved[$quotaId] = min($count, $quotaCapacity[$quotaId]);
        }

        $generalSeats = $seats === null
            ? null
            : max(0, $seats - array_sum($reserved));

        $selected = [];
        $quotaUsed = [];
        $generalUsed = 0;

        foreach ($ranked as $row) {
            $quotaId = $row['quota_id'];

            if ($quotaId !== null && isset($reserved[$quotaId]) && ($quotaUsed[$quotaId] ?? 0) < $reserved[$quotaId]) {
                $quotaUsed[$quotaId] = ($quotaUsed[$quotaId] ?? 0) + 1;
                $selected[$row['id']] = true;

                continue;
            }

            if ($generalSeats === null || $generalUsed < $generalSeats) {
                $generalUsed++;
                $selected[$row['id']] = true;
            }
        }

        return $selected;
    }

    private function newSeed(): int
    {
        return random_int(1, PHP_INT_MAX);
    }
}
