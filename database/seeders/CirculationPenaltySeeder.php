<?php // database/seeders/CirculationPenaltySeeder.php

namespace Database\Seeders;

use App\Models\AssetType;
use App\Models\CirculationPenalty;
use App\Models\PatronType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class CirculationPenaltySeeder extends Seeder
{
    /**
     * Seed circulation penalty rules for student patrons by asset type.
     */
    public function run(): void
    {
        $studentPatronType = PatronType::query()
            ->whereIn(DB::raw('lower(name)'), ['student', 'students'])
            ->first();

        if ($studentPatronType === null) {
            Log::warning('CirculationPenaltySeeder skipped: student patron_type record not found.');

            return;
        }

        $assetTypes = AssetType::query()->get(['id', 'name']);

        if ($assetTypes->isEmpty()) {
            Log::warning('CirculationPenaltySeeder skipped: no asset_types records found.');

            return;
        }

        $daysByAssetName = [
            'newspaper'     => 2,
            'magazine'      => 3,
            'periodical'    => 3,
            'journal'       => 5,
            'book'          => 7,
            'textbook'      => 7,
            'reference book' => 5,
            'thesis'        => 10,
            'dissertation'  => 10,
            'dvd'           => 5,
            'blu-ray'       => 5,
            'cd-rom'        => 5,
            'audiobook'     => 7,
        ];

        try {
            DB::transaction(function () use ($studentPatronType, $assetTypes, $daysByAssetName): void {
                foreach ($assetTypes as $assetType) {
                    $normalizedName = Str::lower(trim((string) $assetType->name));
                    $lostAfterDays = $daysByAssetName[$normalizedName] ?? 7;

                    CirculationPenalty::firstOrCreate(
                        [
                            'patron_type_id' => $studentPatronType->id,
                            'asset_type_id'  => $assetType->id,
                        ],
                        [
                            'lost_after_days' => $lostAfterDays,
                        ]
                    );
                }
            });
        } catch (Throwable $e) {
            Log::error('CirculationPenaltySeeder failed: ' . $e->getMessage(), ['exception' => $e]);
            throw $e;
        }
    }
}
