<?php // database/seeders/AdviserSeeder.php

namespace Database\Seeders;

use App\Models\Adviser;
use App\Models\Department;
use Faker\Factory as FakerFactory;
use Illuminate\Database\Seeder;
use Illuminate\Database\UniqueConstraintViolationException;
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
        $maxAttempts = $targetCount * 20;

        $usedContacts = Adviser::query()
            ->whereNotNull('contact_number')
            ->pluck('contact_number')
            ->map(fn ($v) => preg_replace('/\D+/', '', trim((string) $v)) ?? '')
            ->filter()
            ->flip()
            ->all();

        $usedEmails = Adviser::query()
            ->whereNotNull('email')
            ->pluck('email')
            ->map(fn ($v) => Str::lower(trim((string) $v)))
            ->filter()
            ->flip()
            ->all();

        try {
            DB::transaction(function () use (
                $faker,
                $departmentIds,
                $targetCount,
                $maxAttempts,
                &$usedContacts,
                &$usedEmails,
                &$created,
                &$attempts
            ): void {
                while ($created < $targetCount && $attempts < $maxAttempts) {
                    $attempts++;

                    $departmentId = (int) $departmentIds[array_rand($departmentIds)];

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

                    $contactNumber = null;
                    for ($c = 0; $c < 20; $c++) {
                        $candidateContact = '09' . str_pad(
                            (string) random_int(100000000, 999999999),
                            9,
                            '0',
                            STR_PAD_LEFT
                        );
                        $candidateContact = substr($candidateContact, 0, 20);

                        if (! isset($usedContacts[$candidateContact])) {
                            $contactNumber = $candidateContact;
                            break;
                        }
                    }

                    if ($contactNumber === null) {
                        continue;
                    }

                    $email = null;
                    for ($i = 0; $i < 20; $i++) {
                        $local = preg_replace('/[^a-z0-9]/', '', $firstName . '.' . $lastName);
                        $local = substr($local ?: 'adviser', 0, 30);
                        $candidateEmail = Str::lower(substr(
                            "{$local}.{$created}.{$attempts}." . random_int(100, 99999) . '@bps-lms.edu.ph',
                            0,
                            100
                        ));

                        if (! isset($usedEmails[$candidateEmail])) {
                            $email = $candidateEmail;
                            break;
                        }
                    }

                    if ($email === null) {
                        continue;
                    }

                    try {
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

                        $usedContacts[$contactNumber] = true;
                        $usedEmails[$email] = true;

                        if ($adviser->wasRecentlyCreated) {
                            $created++;
                        }
                    } catch (UniqueConstraintViolationException) {
                        $usedContacts[$contactNumber] = true;
                        unset($usedEmails[$email]);
                    }
                }
            });
        } catch (Throwable $e) {
            Log::error('AdviserSeeder failed: ' . $e->getMessage(), ['exception' => $e]);
            throw $e;
        }
    }
}
