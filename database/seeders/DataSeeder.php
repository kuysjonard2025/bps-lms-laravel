<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DataSeeder extends Seeder
{
    /**
     * Seed optional sample/demo data when DATA_SEEDER is enabled.
     */
    public function run(): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $this->call([
            AuthorSeeder::class,
            PublisherSeeder::class,
            GeneralReferenceSeeder::class,
            AssetTypeSeeder::class,
            CatalogSeeder::class,
            VendorSeeder::class,
            GradeLevelSeeder::class,
            SectionSeeder::class,
            DepartmentSeeder::class,
            StrandSeeder::class,
            AdviserSeeder::class,
            AssistantUserSeeder::class,
            PatronSeeder::class,
            CirculationPenaltySeeder::class,
            AcquisitionSeeder::class,
        ]);
    }

    private function isEnabled(): bool
    {
        $value = $_ENV['DATA_SEEDER']
            ?? $_SERVER['DATA_SEEDER']
            ?? env('DATA_SEEDER', false);

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
