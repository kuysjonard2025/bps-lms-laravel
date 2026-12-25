<?php // database/seeders/AssistantUserSeeder.php

namespace Database\Seeders;

use App\Models\User;
use Faker\Factory as FakerFactory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Throwable;

class AssistantUserSeeder extends Seeder
{
    /**
     * Seed sample assistant user accounts aligned with AssistantUsersTab rules.
     */
    public function run(): void
    {
        $assistantRole = Role::firstOrCreate(['name' => 'assistant']);

        $faker = FakerFactory::create();
        $targetCount = 10;
        $created = 0;
        $attempts = 0;
        $maxAttempts = $targetCount * 25;

        $usedUsernames = User::query()
            ->pluck('username')
            ->map(fn ($v) => Str::lower(trim((string) $v)))
            ->flip()
            ->all();

        $usedEmails = User::query()
            ->whereNotNull('email')
            ->pluck('email')
            ->map(fn ($v) => Str::lower(trim((string) $v)))
            ->flip()
            ->all();

        $usedPhones = User::query()
            ->whereNotNull('contact_number')
            ->pluck('contact_number')
            ->map(fn ($v) => preg_replace('/\D+/', '', (string) $v) ?? '')
            ->filter()
            ->flip()
            ->all();

        $defaultPasswordHash = Hash::make('Assistant2026');
        $suffixes = ['jr', 'sr', 'ii', 'iii'];

        try {
            DB::transaction(function () use (
                $faker,
                $assistantRole,
                $suffixes,
                $targetCount,
                $maxAttempts,
                $defaultPasswordHash,
                &$usedUsernames,
                &$usedEmails,
                &$usedPhones,
                &$created,
                &$attempts
            ): void {
                $this->syncPostgresSequence('users', 'id');

                while ($created < $targetCount && $attempts < $maxAttempts) {
                    $attempts++;

                    $firstName = $this->cleanAlphaName($faker->firstName(), 50);
                    $middleName = random_int(1, 100) <= 70
                        ? $this->cleanAlphaName($faker->lastName(), 50)
                        : null;
                    $lastName = $this->cleanAlphaName($faker->lastName(), 50);
                    $suffix = random_int(1, 100) <= 8
                        ? Str::lower(substr($suffixes[array_rand($suffixes)], 0, 10))
                        : null;

                    if ($firstName === null || $lastName === null) {
                        continue;
                    }

                    $nameQuery = User::query()
                        ->where('first_name', $firstName)
                        ->where('last_name', $lastName);

                    $nameQuery = $middleName === null
                        ? $nameQuery->whereNull('middle_name')
                        : $nameQuery->where('middle_name', $middleName);

                    $nameQuery = $suffix === null
                        ? $nameQuery->whereNull('suffix')
                        : $nameQuery->where('suffix', $suffix);

                    if ($nameQuery->exists()) {
                        continue;
                    }

                    // alpha_dash compatible, <= 20 chars
                    $username = null;
                    $prefix = 'asst_';
                    $base = preg_replace('/[^a-z0-9_-]/', '', substr($firstName, 0, 1) . '_' . $lastName) ?: 'user';
                    for ($i = 0; $i < 15; $i++) {
                        $tag = (string) random_int(10, 9999);
                        $maxBaseLen = max(1, 20 - strlen($prefix) - strlen($tag));
                        $candidate = Str::lower(substr($prefix . substr($base, 0, $maxBaseLen) . $tag, 0, 20));

                        if (! isset($usedUsernames[$candidate])) {
                            $username = $candidate;
                            break;
                        }
                    }

                    if ($username === null) {
                        continue;
                    }

                    // Unique email <= 100 chars
                    $email = null;
                    for ($i = 0; $i < 15; $i++) {
                        $local = preg_replace('/[^a-z0-9]/', '', $firstName . '.' . $lastName) ?: 'assistant';
                        $candidateEmail = Str::lower(substr(
                            $username . '.' . substr($local, 0, 20) . '@bps-lms.edu.ph',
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

                    // Digits-only contact_number (11 digits, matches digits_between:10,15 & <= 20)
                    $contactNumber = null;
                    for ($i = 0; $i < 15; $i++) {
                        $candidatePhone = '09' . str_pad((string) random_int(100000000, 999999999), 9, '0', STR_PAD_LEFT);
                        if (! isset($usedPhones[$candidatePhone])) {
                            $contactNumber = $candidatePhone;
                            break;
                        }
                    }

                    if ($contactNumber === null) {
                        continue;
                    }

                    $address = Str::lower(trim(preg_replace('/\s+/', ' ', mb_substr($faker->address(), 0, 255)) ?? ''));
                    if ($address === '') {
                        $address = 'taguig city, metro manila, philippines';
                    }

                    $user = User::firstOrCreate(
                        ['username' => $username],
                        [
                            'first_name'        => $firstName,
                            'middle_name'       => $middleName,
                            'last_name'         => $lastName,
                            'suffix'            => $suffix,
                            'address'           => $address,
                            'contact_number'    => $contactNumber,
                            'email'             => $email,
                            'email_verified_at' => now(),
                            'password'          => $defaultPasswordHash,
                            'role'              => 'assistant',
                        ]
                    );

                    if (! $user->hasRole($assistantRole->name)) {
                        $user->assignRole($assistantRole);
                    }

                    if ($user->wasRecentlyCreated) {
                        $usedUsernames[$username] = true;
                        $usedEmails[$email] = true;
                        $usedPhones[$contactNumber] = true;
                        $created++;
                    }
                }
            });
        } catch (Throwable $e) {
            Log::error('AssistantUserSeeder failed: ' . $e->getMessage(), ['exception' => $e]);
            throw $e;
        }
    }

    private function cleanAlphaName(?string $value, int $maxLength): ?string
    {
        if ($value === null) {
            return null;
        }

        $clean = Str::lower(trim(preg_replace('/\s+/', ' ', $value) ?? ''));

        if ($clean === '') {
            return null;
        }

        return mb_substr($clean, 0, $maxLength);
    }

    private function syncPostgresSequence(string $table, string $column): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        $maxId = DB::table($table)->max($column);

        if ($maxId === null) {
            return;
        }

        DB::statement(
            'SELECT setval(pg_get_serial_sequence(?, ?), ?, true)',
            [$table, $column, (int) $maxId]
        );
    }
}
