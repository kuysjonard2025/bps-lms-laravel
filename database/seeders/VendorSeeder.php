<?php // database/seeders/VendorSeeder.php

namespace Database\Seeders;

use App\Models\Vendor;
use Faker\Factory as FakerFactory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class VendorSeeder extends Seeder
{
    /**
     * Seed the application's vendors table.
     */
    public function run(): void
    {
        $faker = FakerFactory::create();
        $targetCount = 50;
        $created = 0;
        $attempts = 0;
        $maxAttempts = $targetCount * 15;

        $usedPhones = Vendor::query()
            ->whereNotNull('contact_number')
            ->pluck('contact_number')
            ->map(fn ($v) => Str::lower(trim((string) $v)))
            ->flip()
            ->all();

        $usedEmails = Vendor::query()
            ->whereNotNull('contact_email')
            ->pluck('contact_email')
            ->map(fn ($v) => Str::lower(trim((string) $v)))
            ->flip()
            ->all();

        try {
            DB::transaction(function () use (
                $faker,
                $targetCount,
                $maxAttempts,
                &$usedPhones,
                &$usedEmails,
                &$created,
                &$attempts
            ): void {
                while ($created < $targetCount && $attempts < $maxAttempts) {
                    $attempts++;

                    // ~70% suppliers, ~30% donors
                    $type = random_int(1, 100) <= 70 ? 'supplier' : 'donor';

                    $companyName = Str::lower(trim(mb_substr($faker->company(), 0, 100)));
                    if ($companyName === '') {
                        continue;
                    }

                    $isSupplier = $type === 'supplier';
                    $companyAddress = ($isSupplier || random_int(1, 100) <= 65)
                        ? Str::lower(trim(mb_substr($faker->address(), 0, 255)))
                        : null;

                    $compositeKey = [
                        'company_name'    => $companyName,
                        'company_address' => $companyAddress,
                    ];

                    if (Vendor::query()->where($compositeKey)->exists()) {
                        continue;
                    }

                    $firstName = Str::lower(trim(mb_substr($faker->firstName(), 0, 100)));
                    $middleName = random_int(1, 100) <= 75
                        ? Str::lower(trim(mb_substr($faker->firstName(), 0, 100)))
                        : null;
                    $lastName = Str::lower(trim(mb_substr($faker->lastName(), 0, 100)));

                    if ($firstName === '' || $lastName === '') {
                        continue;
                    }

                    // Unique phone (required for suppliers, optional for donors)
                    $contactNumber = null;
                    if ($isSupplier || random_int(1, 100) <= 60) {
                        for ($i = 0; $i < 15; $i++) {
                            $candidatePhone = '09' . str_pad((string) random_int(100000000, 999999999), 9, '0', STR_PAD_LEFT);
                            $candidatePhone = Str::lower(substr($candidatePhone, 0, 20));
                            if (! isset($usedPhones[$candidatePhone])) {
                                $contactNumber = $candidatePhone;
                                $usedPhones[$candidatePhone] = true;
                                break;
                            }
                        }
                        if ($isSupplier && $contactNumber === null) {
                            continue;
                        }
                    }

                    // Unique email (required for suppliers, optional for donors)
                    $contactEmail = null;
                    if ($isSupplier || random_int(1, 100) <= 60) {
                        for ($i = 0; $i < 15; $i++) {
                            $local = preg_replace('/[^a-z0-9]/', '', $firstName . '.' . $lastName);
                            $local = substr($local ?: 'vendor', 0, 30);
                            $candidateEmail = Str::lower(substr(
                                "{$local}.{$created}.{$attempts}." . random_int(10, 999) . '@example.org',
                                0,
                                100
                            ));
                            if (! isset($usedEmails[$candidateEmail])) {
                                $contactEmail = $candidateEmail;
                                $usedEmails[$candidateEmail] = true;
                                break;
                            }
                        }
                        if ($isSupplier && $contactEmail === null) {
                            continue;
                        }
                    }

                    $vendor = Vendor::firstOrCreate(
                        $compositeKey,
                        [
                            'type'                 => $type,
                            'company_address'      => $companyAddress,
                            'contact_first_name'   => $firstName,
                            'contact_middle_name'  => $middleName,
                            'contact_last_name'    => $lastName,
                            'contact_number'       => $contactNumber,
                            'contact_email'        => $contactEmail,
                        ]
                    );

                    if ($vendor->wasRecentlyCreated) {
                        $created++;
                    }
                }
            });
        } catch (Throwable $e) {
            Log::error('VendorSeeder failed: ' . $e->getMessage(), ['exception' => $e]);
            throw $e;
        }
    }
}
