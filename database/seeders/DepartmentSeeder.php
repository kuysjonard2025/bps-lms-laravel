<?php // database/seeders/DepartmentSeeder.php

namespace Database\Seeders;

use App\Models\Department;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class DepartmentSeeder extends Seeder
{
    /**
     * Seed the application's departments table (JHS & SHS only).
     */
    public function run(): void
    {
        $departments = [
            ['name' => 'junior high school', 'code' => 'jhs'],
            ['name' => 'senior high school', 'code' => 'shs'],
        ];

        try {
            DB::transaction(function () use ($departments): void {
                foreach ($departments as $entry) {
                    $name = Str::lower(trim(mb_substr($entry['name'], 0, 100)));
                    $code = Str::lower(trim(mb_substr($entry['code'], 0, 20)));

                    if ($name === '' || $code === '') {
                        continue;
                    }

                    Department::firstOrCreate(
                        ['code' => $code],
                        ['name' => $name]
                    );
                }
            });
        } catch (Throwable $e) {
            Log::error('DepartmentSeeder failed: ' . $e->getMessage(), ['exception' => $e]);
            throw $e;
        }
    }
}
