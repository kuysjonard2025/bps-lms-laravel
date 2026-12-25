<?php // database/seeders/PatronSeeder.php

namespace Database\Seeders;

use App\Models\Adviser;
use App\Models\Department;
use App\Models\GradeLevel;
use App\Models\Patron;
use App\Models\PatronType;
use App\Models\Section;
use App\Models\Strand;
use Faker\Factory as FakerFactory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class PatronSeeder extends Seeder
{
    /**
     * Seed sample patron records (JHS & SHS aligned).
     */
    public function run(): void
    {
        $patronTypeIds = PatronType::query()->pluck('id')->all();

        if (empty($patronTypeIds)) {
            Log::warning('PatronSeeder skipped: no patron_types records found.');

            return;
        }

        $gradeLevels = GradeLevel::query()
            ->whereIn('code', ['g7', 'g8', 'g9', 'g10', 'g11', 'g12'])
            ->pluck('id', 'code')
            ->all();

        $departments = Department::query()
            ->whereIn('code', ['jhs', 'shs'])
            ->pluck('id', 'code')
            ->all();

        $sectionIds = Section::query()->pluck('id')->all();
        $strandIds = Strand::query()->pluck('id')->all();

        $advisersByDept = Adviser::query()
            ->get(['id', 'department_id'])
            ->groupBy('department_id')
            ->map(fn ($group) => $group->pluck('id')->all())
            ->all();

        $allAdviserIds = Adviser::query()->pluck('id')->all();

        $faker = FakerFactory::create();
        $targetCount = 50;
        $created = 0;
        $attempts = 0;
        $maxAttempts = $targetCount * 20;

        $usedSchoolIds = Patron::query()
            ->pluck('school_id')
            ->map(fn ($v) => Str::lower(trim((string) $v)))
            ->flip()
            ->all();

        $usedRfidTags = Patron::query()
            ->pluck('rfid_tag')
            ->map(fn ($v) => Str::lower(trim((string) $v)))
            ->flip()
            ->all();

        $usedPhones = Patron::query()
            ->pluck('contact_number')
            ->map(fn ($v) => Str::lower(trim((string) $v)))
            ->flip()
            ->all();

        $usedEmails = Patron::query()
            ->pluck('email')
            ->map(fn ($v) => Str::lower(trim((string) $v)))
            ->flip()
            ->all();

        $shsCodes = ['g11', 'g12'];
        $gradeCodes = array_keys($gradeLevels);
        $statuses = ['active', 'active', 'active', 'active', 'inactive', 'suspended'];
        $suffixes = ['jr.', 'sr.', 'ii', 'iii'];

        try {
            DB::transaction(function () use (
                $faker,
                $patronTypeIds,
                $gradeLevels,
                $gradeCodes,
                $shsCodes,
                $departments,
                $sectionIds,
                $strandIds,
                $advisersByDept,
                $allAdviserIds,
                $statuses,
                $suffixes,
                $targetCount,
                $maxAttempts,
                &$usedSchoolIds,
                &$usedRfidTags,
                &$usedPhones,
                &$usedEmails,
                &$created,
                &$attempts
            ): void {
                while ($created < $targetCount && $attempts < $maxAttempts) {
                    $attempts++;

                    $schoolId = null;
                    for ($i = 0; $i < 15; $i++) {
                        $candidate = Str::lower(sprintf(
                            'bps-%d-%05d',
                            random_int(2023, 2026),
                            random_int(1, 99999)
                        ));
                        if (! isset($usedSchoolIds[$candidate])) {
                            $schoolId = $candidate;
                            break;
                        }
                    }

                    $rfidTag = null;
                    for ($i = 0; $i < 15; $i++) {
                        $candidate = Str::lower(sprintf(
                            'rfid%010d',
                            random_int(1, 9999999999)
                        ));
                        if (! isset($usedRfidTags[$candidate])) {
                            $rfidTag = $candidate;
                            break;
                        }
                    }

                    $contactNumber = null;
                    for ($i = 0; $i < 15; $i++) {
                        $candidate = '09' . str_pad((string) random_int(100000000, 999999999), 9, '0', STR_PAD_LEFT);
                        if (! isset($usedPhones[$candidate])) {
                            $contactNumber = $candidate;
                            break;
                        }
                    }

                    $firstName = Str::lower(trim(mb_substr($faker->firstName(), 0, 50)));
                    $middleName = random_int(1, 100) <= 75
                        ? Str::lower(trim(mb_substr($faker->lastName(), 0, 50)))
                        : null;
                    $lastName = Str::lower(trim(mb_substr($faker->lastName(), 0, 50)));
                    $suffix = random_int(1, 100) <= 8
                        ? Str::lower($suffixes[array_rand($suffixes)])
                        : null;

                    if ($firstName === '' || $lastName === '' || $schoolId === null || $rfidTag === null || $contactNumber === null) {
                        continue;
                    }

                    $email = null;
                    for ($i = 0; $i < 15; $i++) {
                        $local = preg_replace('/[^a-z0-9]/', '', $firstName . '.' . $lastName) ?: 'patron';
                        $candidate = Str::lower(substr(
                            substr($local, 0, 24) . '.' . str_replace('bps-', '', $schoolId) . '.' . random_int(10, 999) . '@bps-lms.edu.ph',
                            0,
                            100
                        ));
                        if (! isset($usedEmails[$candidate])) {
                            $email = $candidate;
                            break;
                        }
                    }

                    if ($email === null) {
                        continue;
                    }

                    $address = Str::lower(trim($faker->address()));
                    if ($address === '') {
                        $address = 'taguig city, metro manila, philippines';
                    }

                    $patronTypeId = $patronTypeIds[array_rand($patronTypeIds)];

                    $gradeLevelId = null;
                    $departmentId = null;
                    $strandId = null;
                    $sectionId = ! empty($sectionIds) && random_int(1, 100) <= 90
                        ? $sectionIds[array_rand($sectionIds)]
                        : null;

                    if (! empty($gradeCodes)) {
                        $gradeCode = $gradeCodes[array_rand($gradeCodes)];
                        $gradeLevelId = $gradeLevels[$gradeCode];
                        $isShs = in_array($gradeCode, $shsCodes, true);

                        if ($isShs) {
                            $departmentId = $departments['shs'] ?? ($departments['jhs'] ?? null);
                            $strandId = ! empty($strandIds) ? $strandIds[array_rand($strandIds)] : null;
                        } else {
                            $departmentId = $departments['jhs'] ?? ($departments['shs'] ?? null);
                            $strandId = null;
                        }
                    }

                    $adviserId = null;
                    if ($departmentId !== null && ! empty($advisersByDept[$departmentId])) {
                        $deptAdvisers = $advisersByDept[$departmentId];
                        $adviserId = $deptAdvisers[array_rand($deptAdvisers)];
                    } elseif (! empty($allAdviserIds) && random_int(1, 100) <= 70) {
                        $adviserId = $allAdviserIds[array_rand($allAdviserIds)];
                    }

                    $status = $statuses[array_rand($statuses)];

                    $patron = Patron::firstOrCreate(
                        ['school_id' => $schoolId],
                        [
                            'rfid_tag'       => $rfidTag,
                            'first_name'     => $firstName,
                            'middle_name'    => $middleName,
                            'last_name'      => $lastName,
                            'suffix'         => $suffix,
                            'address'        => $address,
                            'contact_number' => $contactNumber,
                            'email'          => $email,
                            'patron_type_id' => $patronTypeId,
                            'grade_level_id' => $gradeLevelId,
                            'section_id'     => $sectionId,
                            'department_id'  => $departmentId,
                            'strand_id'      => $strandId,
                            'adviser_id'     => $adviserId,
                            'status'         => $status,
                        ]
                    );

                    if ($patron->wasRecentlyCreated) {
                        $usedSchoolIds[$schoolId] = true;
                        $usedRfidTags[$rfidTag] = true;
                        $usedPhones[$contactNumber] = true;
                        $usedEmails[$email] = true;
                        $created++;
                    }
                }
            });
        } catch (Throwable $e) {
            Log::error('PatronSeeder failed: ' . $e->getMessage(), ['exception' => $e]);
            throw $e;
        }
    }
}
