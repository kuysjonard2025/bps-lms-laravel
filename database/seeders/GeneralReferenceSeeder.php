<?php

namespace Database\Seeders;

use App\Models\GeneralReference;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class GeneralReferenceSeeder extends Seeder
{
    /**
     * Seed the application's general_references table.
     */
    public function run(): void
    {
        $references = [
            'national history',
            'information technology',
            'mathematics',
            'english',
            'novel',
            'world history',
            'philippine history',
            'science',
            'biology',
            'chemistry',
            'physics',
            'earth science',
            'computer science',
            'programming',
            'software engineering',
            'database systems',
            'networking',
            'cybersecurity',
            'artificial intelligence',
            'filipino',
            'literature',
            'world literature',
            'philippine literature',
            'fiction',
            'non-fiction',
            'biography',
            'autobiography',
            'poetry',
            'drama',
            'short stories',
            'encyclopedia',
            'dictionary',
            'thesaurus',
            'almanac',
            'atlas',
            'geography',
            'social studies',
            'economics',
            'business and management',
            'accounting',
            'entrepreneurship',
            'psychology',
            'sociology',
            'philosophy',
            'religion and theology',
            'political science',
            'law and governance',
            'arts and design',
            'music',
            'physical education and health',
        ];

        foreach ($references as $name) {
            $cleanName = Str::lower(trim($name));

            if ($cleanName === '') {
                continue;
            }

            GeneralReference::firstOrCreate(['name' => $cleanName]);
        }
    }
}
