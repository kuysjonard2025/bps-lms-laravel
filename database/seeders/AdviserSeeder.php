<?php // database/seeders/AdviserSeeder.php

namespace Database\Seeders;

use App\Models\Adviser;
use App\Models\Department;
use Faker\Factory as FakerFactory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class AdviserSeeder extends Seeder
{
    /**
     * Seed the application's advisers table.
     */
    public function run(): void
    {
        $departmentIds = Department::query()
            ->whereIn('code', ['jhs', 'shs'])
            ->pluck('id')
            ->all();

        if (empty($departmentIds)) {
            $departmentIds = Department::query()->pluck('id')->all();
        }

        if (empty($departmentIds)) {
            Log::warning('AdviserSeeder skipped: no departments found in departments table.');

            return;
        }

        $faker = FakerFactory::create();
        $targetCount = 30;
        $created = 0;
        $attempts = 0;
        $maxAttempts = $targetCount * 15;

        $usedEmails = Adviser::query()
            ->whereNotNull('email')
            ->pluck('email')
            ->map(fn ($v) => Str::lower(trim((string) $v)))
            ->flip()
            ->all();

        try {
            DB::transaction(function () use (
                $faker,
                $departmentIds,
                $targetCount,
                $maxAttempts,
                &$usedEmails,
                &$created,
                &$attempts
            ): void {
                while ($created < $targetCount && $attempts < $maxAttempts) {
                    $attempts++;

                    $departmentId = $departmentIds[array_rand($departmentIds)];

                    $firstName = Str::lower(trim(mb_substr($faker->firstName(), 0, 100)));
                    $middleName = random_int(1, 100) <= 80
                        ? Str::lower(trim(mb_substr($faker->lastName(), 0, 100)))
                        : null;
                    $lastName = Str::lower(trim(mb_substr($faker->lastName(), 0, 100)));

                    if ($firstName === '' || $lastName === '') {
                        continue;
                    }

                    $existingQuery = Adviser::query()
                        ->where('department_id', $departmentId)
                        ->where('first_name', $firstName)
                        ->where('last_name', $lastName);

                    if ($middleName === null) {
                        $existingQuery->whereNull('middle_name');
                    } else {
                        $existingQuery->where('middle_name', $middleName);
                    }

                    if ($existingQuery->exists()) {
                        continue;
                    }

                    $contactNumber = random_int(1, 100) <= 85
                        ? Str::lower(substr(
                            '09' . str_pad((string) random_int(100000000, 999999999), 9, '0', STR_PAD_LEFT),
                            0,
                            20
                        ))
                        : null;

                    $email = null;
                    if (random_int(1, 100) <= 90) {
                        for ($i = 0; $i < 15; $i++) {
                            $local = preg_replace('/[^a-z0-9]/', '', $firstName . '.' . $lastName);
                            $local = substr($local ?: 'adviser', 0, 30);
                            $candidateEmail = Str::lower(substr(
                                "{$local}.{$created}.{$attempts}." . random_int(10, 999) . '@bps-lms.edu.ph',
                                0,
                                100
                            ));

                            if (! isset($usedEmails[$candidateEmail])) {
                                $email = $candidateEmail;
                                $usedEmails[$candidateEmail] = true;
                                break;
                            }
                        }
                    }

                    $adviser = Adviser::firstOrCreate(
                        [
                            'department_id' => $departmentId,
                            'first_name'    => $firstName,
                            'middle_name'   => $middleName,
                            'last_name'     => $lastName,
                        ],
                        [
                            'contact_number' => $contactNumber,
                            'email'          => $email,
                        ]
                    );

                    if ($adviser->wasRecentlyCreated) {
                        $created++;
                    }
                }
            });
        } catch (Throwable $e) {
            Log::error('AdviserSeeder failed: ' . $e->getMessage(), ['exception' => $e]);
            throw $e;
        }
    }
}
