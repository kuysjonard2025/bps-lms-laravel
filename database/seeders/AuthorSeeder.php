<?php

namespace Database\Seeders;

use App\Models\Author;
use Faker\Factory as FakerFactory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class AuthorSeeder extends Seeder
{
    /**
     * Seed the application's authors table.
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

            $name = Str::lower(trim($faker->unique()->name()));

            if ($name === '') {
                continue;
            }

            $author = Author::firstOrCreate(['name' => $name]);

            if ($author->wasRecentlyCreated) {
                $created++;
            }
        }
    }
}
