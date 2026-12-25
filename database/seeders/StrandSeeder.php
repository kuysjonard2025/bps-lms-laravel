<?php // database/seeders/StrandSeeder.php

namespace Database\Seeders;

use App\Models\Strand;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class StrandSeeder extends Seeder
{
    /**
     * Seed the application's strands table (SHS tracks & strands).
     */
    public function run(): void
    {
        $strands = [
            [
                'name' => 'science, technology, engineering, and mathematics',
                'code' => 'stem',
            ],
            [
                'name' => 'accountancy, business, and management',
                'code' => 'abm',
            ],
            [
                'name' => 'humanities and social sciences',
                'code' => 'humss',
            ],
            [
                'name' => 'general academic strand',
                'code' => 'gas',
            ],
            [
                'name' => 'technical-vocational-livelihood - information and communications technology',
                'code' => 'tvl-ict',
            ],
            [
                'name' => 'technical-vocational-livelihood - home economics',
                'code' => 'tvl-he',
            ],
            [
                'name' => 'technical-vocational-livelihood - industrial arts',
                'code' => 'tvl-ia',
            ],
            [
                'name' => 'technical-vocational-livelihood - agri-fishery arts',
                'code' => 'tvl-afa',
            ],
            [
                'name' => 'arts and design',
                'code' => 'ad',
            ],
            [
                'name' => 'sports',
                'code' => 'sports',
            ],
        ];

        try {
            DB::transaction(function () use ($strands): void {
                foreach ($strands as $entry) {
                    $name = Str::lower(trim(mb_substr($entry['name'], 0, 120)));
                    $code = Str::lower(trim(mb_substr($entry['code'], 0, 30)));

                    if ($name === '' || $code === '') {
                        continue;
                    }

                    $existingByName = Strand::query()->where('name', $name)->first();
                    if ($existingByName !== null) {
                        continue;
                    }

                    Strand::firstOrCreate(
                        ['code' => $code],
                        ['name' => $name]
                    );
                }
            });
        } catch (Throwable $e) {
            Log::error('StrandSeeder failed: ' . $e->getMessage(), ['exception' => $e]);
            throw $e;
        }
    }
}
