<?php

namespace Database\Seeders;

use App\Models\AssetType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class AssetTypeSeeder extends Seeder
{
    /**
     * Seed the application's asset_types table.
     */
    public function run(): void
    {
        $assetTypes = [
            'book',
            'magazine',
            'newspaper',
            'thesis',
            'dissertation',
            'journal',
            'periodical',
            'reference book',
            'encyclopedia',
            'dictionary',
            'atlas',
            'manual',
            'workbook',
            'textbook',
            'comic book',
            'graphic novel',
            'monograph',
            'research paper',
            'conference proceeding',
            'report',
            'annual report',
            'pamphlet',
            'brochure',
            'map',
            'globe',
            'photograph',
            'poster',
            'chart',
            'manuscript',
            'archive material',
            'microfilm',
            'microfiche',
            'dvd',
            'blu-ray',
            'cd-rom',
            'audio cd',
            'cassette tape',
            'vinyl record',
            'filmstrip',
            'slide set',
            'e-book',
            'audiobook',
            'database',
            'software media',
            'kit',
            'model',
            'specimen',
            'sheet music',
            'score',
            'other',
        ];

        foreach ($assetTypes as $name) {
            $cleanName = Str::lower(trim($name));

            if ($cleanName === '') {
                continue;
            }

            AssetType::firstOrCreate(['name' => $cleanName]);
        }
    }
}
