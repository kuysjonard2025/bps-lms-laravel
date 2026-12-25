<?php

namespace Database\Seeders;

use App\Models\Publisher;
use Faker\Factory as FakerFactory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class PublisherSeeder extends Seeder
{
    /**
     * Seed the application's publishers table.
     */
    public function run(): void
    {
        $faker = FakerFactory::create();
        $targetCount = 50;
        $created = 0;
        $attempts = 0;
        $maxAttempts = $targetCount * 10;

        while ($created < $targetCount && $attempts < $maxAttempts) {
            $attempts++;

            $name = Str::lower(trim($faker->unique()->company()));

            if ($name === '') {
                continue;
            }

            $publisher = Publisher::firstOrCreate(['name' => $name]);

            if ($publisher->wasRecentlyCreated) {
                $created++;
            }
        }
    }
}
