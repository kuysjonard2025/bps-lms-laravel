<?php // database/seeders/GradeLevelSeeder.php

namespace Database\Seeders;

use App\Models\GradeLevel;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class GradeLevelSeeder extends Seeder
{
    /**
     * Seed the application's grade_levels table (JHS & SHS only).
     */
    public function run(): void
    {
        $gradeLevels = [
            ['name' => 'grade 7', 'code' => 'g7'],
            ['name' => 'grade 8', 'code' => 'g8'],
            ['name' => 'grade 9', 'code' => 'g9'],
            ['name' => 'grade 10', 'code' => 'g10'],
            ['name' => 'grade 11', 'code' => 'g11'],
            ['name' => 'grade 12', 'code' => 'g12'],
        ];

        try {
            DB::transaction(function () use ($gradeLevels): void {
                foreach ($gradeLevels as $entry) {
                    $name = Str::lower(trim($entry['name']));
                    $code = Str::lower(trim($entry['code']));

                    if ($name === '' || $code === '') {
                        continue;
                    }

                    GradeLevel::firstOrCreate(
                        ['code' => $code],
                        ['name' => $name]
                    );
                }
            });
        } catch (Throwable $e) {
            Log::error('GradeLevelSeeder failed: ' . $e->getMessage(), ['exception' => $e]);
            throw $e;
        }
    }
}
