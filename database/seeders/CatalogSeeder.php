<?php

namespace Database\Seeders;

use App\Models\AssetType;
use App\Models\Author;
use App\Models\Catalog;
use App\Models\GeneralReference;
use App\Models\Publisher;
use Faker\Factory as FakerFactory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class CatalogSeeder extends Seeder
{
    /**
     * Seed the application's catalogs table.
     */
    public function run(): void
    {
        $authorIds = Author::query()->pluck('id')->all();
        $publisherIds = Publisher::query()->pluck('id')->all();
        $generalReferenceIds = GeneralReference::query()->pluck('id')->all();
        $assetTypeIds = AssetType::query()->pluck('id')->all();

        if (
            empty($authorIds) ||
            empty($publisherIds) ||
            empty($generalReferenceIds) ||
            empty($assetTypeIds)
        ) {
            Log::warning('CatalogSeeder skipped: missing required foreign key records (authors, publishers, general_references, or asset_types).');

            return;
        }

        $faker = FakerFactory::create();
        $targetCount = 50;
        $created = 0;
        $attempts = 0;
        $maxAttempts = $targetCount * 12;

        $usedIsbns = Catalog::query()
            ->whereNotNull('isbn_issn')
            ->pluck('isbn_issn')
            ->map(fn ($v) => Str::lower(trim((string) $v)))
            ->flip()
            ->all();

        $topicPrefixes = [
            'fundamentals of',
            'introduction to',
            'practical guide to',
            'modern',
            'applied',
            'foundations of',
            'handbook of',
            'principles of',
        ];

        $editions = [
            null,
            '1st ed.',
            '2nd ed.',
            '3rd ed.',
            'rev. ed.',
            'student ed.',
        ];

        try {
            DB::transaction(function () use (
                $faker,
                $authorIds,
                $publisherIds,
                $generalReferenceIds,
                $assetTypeIds,
                $targetCount,
                $maxAttempts,
                $topicPrefixes,
                $editions,
                &$usedIsbns,
                &$created,
                &$attempts
            ): void {
                while ($created < $targetCount && $attempts < $maxAttempts) {
                    $attempts++;

                    $authorId = $authorIds[array_rand($authorIds)];
                    $publisherId = $publisherIds[array_rand($publisherIds)];
                    $generalReferenceId = $generalReferenceIds[array_rand($generalReferenceIds)];
                    $assetTypeId = $assetTypeIds[array_rand($assetTypeIds)];
                    $publicationYear = random_int(1995, 2026);

                    $subjectPhrase = Str::lower(trim(rtrim($faker->words(random_int(2, 4), true), '.')));
                    $rawTitle = random_int(1, 100) <= 65
                        ? $topicPrefixes[array_rand($topicPrefixes)] . ' ' . $subjectPhrase
                        : $subjectPhrase;
                    $title = Str::lower(trim(mb_substr($rawTitle, 0, 255)));

                    if ($title === '') {
                        continue;
                    }

                    $compositeAttributes = [
                        'title'                => $title,
                        'author_id'            => $authorId,
                        'asset_type_id'        => $assetTypeId,
                        'publisher_id'         => $publisherId,
                        'general_reference_id' => $generalReferenceId,
                        'publication_year'     => $publicationYear,
                    ];

                    if (Catalog::query()->where($compositeAttributes)->exists()) {
                        continue;
                    }

                    // Generate a unique <= 20 char ISBN-13 (90% populated, 10% null)
                    $isbnIssn = null;
                    if (random_int(1, 100) <= 90) {
                        for ($i = 0; $i < 10; $i++) {
                            $candidate = Str::lower(substr($faker->unique()->isbn13(), 0, 20));
                            if ($candidate !== '' && ! isset($usedIsbns[$candidate])) {
                                $isbnIssn = $candidate;
                                $usedIsbns[$candidate] = true;
                                break;
                            }
                        }
                    }

                    $callPrefix = strtoupper(substr(preg_replace('/[^a-zA-Z]/', '', $title) ?: 'GEN', 0, 3));
                    $callNumber = Str::lower(sprintf(
                        '%s-%d.%d',
                        $callPrefix,
                        random_int(100, 999),
                        random_int(1, 99)
                    ));

                    $editionRaw = $editions[array_rand($editions)];
                    $edition = $editionRaw !== null ? Str::lower(trim($editionRaw)) : null;
                    $description = Str::lower(trim($faker->sentence(random_int(10, 18))));

                    $catalog = Catalog::firstOrCreate(
                        $compositeAttributes,
                        [
                            'isbn_issn'   => $isbnIssn,
                            'call_number' => Str::lower(substr($callNumber, 0, 50)),
                            'edition'     => $edition !== null ? Str::lower(substr($edition, 0, 50)) : null,
                            'description' => $description,
                        ]
                    );

                    if ($catalog->wasRecentlyCreated) {
                        $created++;
                    }
                }
            });
        } catch (Throwable $e) {
            Log::error('CatalogSeeder failed: ' . $e->getMessage(), ['exception' => $e]);
            throw $e;
        }
    }
}
