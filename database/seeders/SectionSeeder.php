<?php // database/seeders/SectionSeeder.php

namespace Database\Seeders;

use App\Models\GradeLevel;
use App\Models\Section;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class SectionSeeder extends Seeder
{
    /**
     * Seed the application's sections table (JHS & SHS only).
     */
    public function run(): void
    {
        $sectionsByGradeCode = [
            'g7'  => ['st. joseph', 'st. peter', 'st. paul'],
            'g8'  => ['st. john', 'st. luke', 'st. mark'],
            'g9'  => ['st. matthew', 'st. thomas', 'st. augustine'],
            'g10' => ['st. francis', 'st. ignatius', 'st. dominic'],
            'g11' => ['stem-a', 'abm-a', 'humss-a'],
            'g12' => ['stem-b', 'abm-b', 'humss-b'],
        ];

        try {
            DB::transaction(function () use ($sectionsByGradeCode): void {
                $gradeLevelsByCode = GradeLevel::query()
                    ->whereIn('code', array_keys($sectionsByGradeCode))
                    ->pluck('id', 'code');

                if ($gradeLevelsByCode->isEmpty()) {
                    Log::warning('SectionSeeder skipped: no matching JHS/SHS grade_levels rows found.');

                    return;
                }

                foreach ($sectionsByGradeCode as $code => $names) {
                    $gradeLevelId = $gradeLevelsByCode->get($code);

                    if (! $gradeLevelId) {
                        Log::warning("SectionSeeder skipped grade code '{$code}': missing in grade_levels.");

                        continue;
                    }

                    foreach ($names as $name) {
                        $cleanName = Str::lower(trim($name));

                        if ($cleanName === '') {
                            continue;
                        }

                        Section::firstOrCreate(
                            ['name' => $cleanName],
                            ['grade_level_id' => $gradeLevelId]
                        );
                    }
                }
            });
        } catch (Throwable $e) {
            Log::error('SectionSeeder failed: ' . $e->getMessage(), ['exception' => $e]);
            throw $e;
        }
    }
}
