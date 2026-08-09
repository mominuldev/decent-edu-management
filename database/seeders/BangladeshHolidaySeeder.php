<?php

namespace Database\Seeders;

use App\Models\Attendance\Holiday;
use App\Models\Branch;
use Illuminate\Database\Seeder;

/**
 * Bangladesh national holidays, so a new branch starts with a working calendar instead of
 * an empty one.
 *
 * Only the fixed-date civil holidays are seeded. Religious dates (Eid, Ashura, Shab-e-Barat,
 * Durga Puja, Buddha Purnima) follow the lunar calendar and are announced each year, so
 * seeding a guess would be worse than seeding nothing — those are added by the branch.
 *
 * firstOrCreate keyed on (branch, date) means re-running never duplicates, and a branch that
 * has edited or deleted a seeded holiday does not get it silently restored on the next seed.
 */
class BangladeshHolidaySeeder extends Seeder
{
    /** [month, day, English title, Bangla title] */
    private const FIXED = [
        [2, 21, 'International Mother Language Day', 'আন্তর্জাতিক মাতৃভাষা দিবস'],
        [3, 17, "Sheikh Mujibur Rahman's Birthday", 'জাতীয় শিশু দিবস'],
        [3, 26, 'Independence Day', 'স্বাধীনতা দিবস'],
        [4, 14, 'Bengali New Year', 'পহেলা বৈশাখ'],
        [5, 1, 'May Day', 'মে দিবস'],
        [8, 15, 'National Mourning Day', 'জাতীয় শোক দিবস'],
        [12, 16, 'Victory Day', 'বিজয় দিবস'],
        [12, 25, 'Christmas Day', 'বড়দিন'],
    ];

    public function run(?int $year = null, ?Branch $onlyBranch = null): void
    {
        $year ??= (int) now()->year;
        $branches = $onlyBranch ? collect([$onlyBranch]) : Branch::all();

        $created = 0;

        foreach ($branches as $branch) {
            foreach (self::FIXED as [$month, $day, $title, $titleBn]) {
                $row = Holiday::withoutGlobalScope('branch')->firstOrCreate(
                    [
                        'branch_id' => $branch->id,
                        'date' => sprintf('%04d-%02d-%02d', $year, $month, $day),
                    ],
                    [
                        'title' => $title,
                        'name_bn' => $titleBn,
                        'type' => 'public',
                        'status' => true,
                    ],
                );

                if ($row->wasRecentlyCreated) {
                    $created++;
                }
            }
        }

        $this->command?->info("Seeded {$created} Bangladesh national holiday(s) for {$year}.");
    }
}
