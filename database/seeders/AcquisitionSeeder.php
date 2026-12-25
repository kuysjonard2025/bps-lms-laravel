<?php // database/seeders/AcquisitionSeeder.php

namespace Database\Seeders;

use App\Models\Acquisition;
use App\Models\Catalog;
use App\Models\Vendor;
use Faker\Factory as FakerFactory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class AcquisitionSeeder extends Seeder
{
    /**
     * Seed sample acquisition records aligned with Acquisitions Livewire rules.
     */
    public function run(): void
    {
        $catalogIds = Catalog::query()->pluck('id')->all();

        if (empty($catalogIds)) {
            Log::warning('AcquisitionSeeder skipped: no catalogs records found.');

            return;
        }

        $supplierIds = Vendor::query()
            ->where(DB::raw('lower(coalesce(type, \'\'))'), 'like', '%supplier%')
            ->pluck('id')
            ->all();

        $donorIds = Vendor::query()
            ->where(DB::raw('lower(coalesce(type, \'\'))'), 'like', '%donor%')
            ->pluck('id')
            ->all();

        $allVendorIds = Vendor::query()->pluck('id')->all();

        if (empty($allVendorIds)) {
            Log::warning('AcquisitionSeeder skipped: no vendors records found.');

            return;
        }

        $faker = FakerFactory::create();
        $targetCount = 40;
        $created = 0;
        $attempts = 0;
        $maxAttempts = $targetCount * 20;

        $usedAcquisitionNumbers = Acquisition::query()
            ->pluck('acquisition_number')
            ->map(fn ($v) => Str::lower(trim((string) $v)))
            ->flip()
            ->all();

        $year = now()->year;
        $nextSeq = $this->startingSequence($usedAcquisitionNumbers, $year);

        $today = now()->startOfDay();
        $maxDeliveryDate = now()->addMonths(2)->startOfDay();

        try {
            DB::transaction(function () use (
                $faker,
                $catalogIds,
                $supplierIds,
                $donorIds,
                $allVendorIds,
                $year,
                $today,
                $maxDeliveryDate,
                $targetCount,
                $maxAttempts,
                &$nextSeq,
                &$usedAcquisitionNumbers,
                &$created,
                &$attempts
            ): void {
                while ($created < $targetCount && $attempts < $maxAttempts) {
                    $attempts++;

                    $deliveryType = random_int(1, 100) <= 75 ? 'purchase' : 'donation';

                    if ($deliveryType === 'donation') {
                        $vendorId = ! empty($donorIds)
                            ? $donorIds[array_rand($donorIds)]
                            : $allVendorIds[array_rand($allVendorIds)];
                        $unitCost = 0.00;
                    } else {
                        $vendorId = ! empty($supplierIds)
                            ? $supplierIds[array_rand($supplierIds)]
                            : $allVendorIds[array_rand($allVendorIds)];
                        $unitCost = round(random_int(5000, 45000) / 100, 2);
                    }

                    $catalogId = $catalogIds[array_rand($catalogIds)];

                    // Group multiple items under shared invoices occasionally (matching saveAndCreateAnother flow)
                    $txnSeed = random_int(1, 100) <= 30
                        ? random_int(1, 12)
                        : random_int(100, 99999);
                    $txnPrefix = $deliveryType === 'donation' ? 'don' : 'po';
                    $transactionNumber = Str::lower(substr(
                        "{$txnPrefix}-{$year}-" . str_pad((string) $txnSeed, 4, '0', STR_PAD_LEFT),
                        0,
                        50
                    ));

                    $compositeExists = Acquisition::query()
                        ->where('transaction_number', $transactionNumber)
                        ->where('catalog_id', $catalogId)
                        ->where('vendor_id', $vendorId)
                        ->exists();

                    if ($compositeExists) {
                        continue;
                    }

                    $quantityOrdered = random_int(1, 25);
                    $statusRoll = random_int(1, 100);

                    if ($statusRoll <= 35) {
                        $status = 'pending';
                        $quantityReceived = 0;
                        $receivedDate = null;
                    } elseif ($statusRoll <= 65) {
                        $status = 'partial';
                        $quantityReceived = $quantityOrdered > 1
                            ? random_int(1, $quantityOrdered - 1)
                            : 0;
                        if ($quantityReceived === 0) {
                            $status = 'pending';
                            $receivedDate = null;
                        } else {
                            $receivedDate = now()->subDays(random_int(0, 14))->format('Y-m-d');
                        }
                    } else {
                        $status = 'delivered';
                        $quantityReceived = $quantityOrdered;
                        $receivedDate = now()->subDays(random_int(0, 21))->format('Y-m-d');
                    }

                    $deliveryOffsetDays = random_int(0, min(60, max(1, $today->diffInDays($maxDeliveryDate))));
                    $deliveryDate = $today->copy()->addDays($deliveryOffsetDays)->format('Y-m-d');

                    $acquisitionNumber = null;
                    for ($i = 0; $i < 20; $i++) {
                        $candidate = sprintf('acq-%d-%03d', $year, $nextSeq++);
                        if (! isset($usedAcquisitionNumbers[$candidate])) {
                            $acquisitionNumber = $candidate;
                            break;
                        }
                    }

                    if ($acquisitionNumber === null) {
                        continue;
                    }

                    $remarks = random_int(1, 100) <= 65
                        ? Str::lower(trim($faker->sentence(random_int(5, 10))))
                        : null;

                    $acquisition = Acquisition::firstOrCreate(
                        [
                            'transaction_number' => $transactionNumber,
                            'catalog_id'         => $catalogId,
                            'vendor_id'          => $vendorId,
                        ],
                        [
                            'acquisition_number' => $acquisitionNumber,
                            'status'             => $status,
                            'delivery_type'      => $deliveryType,
                            'quantity_ordered'   => $quantityOrdered,
                            'quantity_received'  => $quantityReceived,
                            'unit_cost'          => $unitCost,
                            'delivery_date'      => $deliveryDate,
                            'received_date'      => $receivedDate,
                            'remarks'            => $remarks,
                        ]
                    );

                    if ($acquisition->wasRecentlyCreated) {
                        $usedAcquisitionNumbers[$acquisitionNumber] = true;
                        $created++;
                    }
                }
            });
        } catch (Throwable $e) {
            Log::error('AcquisitionSeeder failed: ' . $e->getMessage(), ['exception' => $e]);
            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $usedAcquisitionNumbers
     */
    private function startingSequence(array $usedAcquisitionNumbers, int $year): int
    {
        $prefix = "acq-{$year}-";
        $max = 0;

        foreach (array_keys($usedAcquisitionNumbers) as $number) {
            if (str_starts_with($number, $prefix) && preg_match('/-(\d+)$/', $number, $matches)) {
                $max = max($max, (int) $matches[1]);
            }
        }

        return $max + 1;
    }
}
