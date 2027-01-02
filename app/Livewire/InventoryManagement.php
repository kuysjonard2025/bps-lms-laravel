<?php

namespace App\Livewire;

use App\Livewire\Helpers\SanitizesInputs;
use App\Models\Accession;
use App\Models\Acquisition;
use App\Models\AssetType;
use App\Models\Catalog;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator as ConcreteLengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

#[Layout('components.layouts.app')]
#[Title('Inventory Summary')]
class InventoryManagement extends Component
{
    use WithPagination, SanitizesInputs;

    public string $search = '';
    public string $assetTypeFilter = 'all';
    public string $assetTypeSearch = '';
    public int $perPage = 10;

    private function ensureAuthorized(): bool
    {
        if (! Auth::check()) {
            $this->dispatch('toast', message: 'Your session has expired. Please log in again.', type: 'error');

            return false;
        }

        $user = Auth::user();
        $allowedRoles = ['librarian', 'assistant'];

        $hasAccess = method_exists($user, 'hasAnyRole')
            ? $user->hasAnyRole($allowedRoles)
            : in_array(Str::lower(trim((string) ($user->role ?? ''))), $allowedRoles, true);

        if (! $hasAccess) {
            $this->dispatch('toast', message: 'You are not authorized to export inventory reports.', type: 'error');

            return false;
        }

        return true;
    }

    private function normalizeLower(?string $value, int $maxLength = 100): string
    {
        $clean = Str::lower(trim(strip_tags((string) $value)));

        if ($maxLength > 0 && mb_strlen($clean) > $maxLength) {
            $clean = mb_substr($clean, 0, $maxLength);
        }

        return $clean;
    }

    private function likeOperator(): string
    {
        return DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
    }

    public function updatedSearch(): void
    {
        $this->search = $this->normalizeLower($this->search);
        $this->resetPage('inventoryPage');
    }

    public function updatedPerPage(mixed $value): void
    {
        $allowed = [10, 15, 25, 50];
        $this->perPage = in_array((int) $value, $allowed, true) ? (int) $value : 15;
        $this->resetPage('inventoryPage');
    }

    public function updatedAssetTypeSearch(mixed $value): void
    {
        $clean = $this->normalizeLower((string) $value);
        $this->assetTypeSearch = $clean;

        if ($clean === '' || $clean === 'all asset types') {
            $this->assetTypeFilter = 'all';
            $this->resetPage('inventoryPage');

            return;
        }

        try {
            $matched = AssetType::query()
                ->where('name', $this->likeOperator(), $clean)
                ->first();

            if ($matched) {
                $this->assetTypeFilter = (string) $matched->id;
                $this->assetTypeSearch = Str::title((string) $matched->name);
                $this->resetPage('inventoryPage');
            }
        } catch (Throwable $e) {
            Log::error('Error matching asset type search: ' . $e->getMessage());
        }
    }

    public function selectAssetType(string $typeId): void
    {
        $normalizedId = Str::lower(trim($typeId));

        if ($normalizedId === 'all' || $normalizedId === '') {
            $this->assetTypeFilter = 'all';
            $this->assetTypeSearch = '';
            $this->resetPage('inventoryPage');

            return;
        }

        try {
            $type = AssetType::query()->find($normalizedId);
            if ($type) {
                $this->assetTypeFilter = (string) $type->id;
                $this->assetTypeSearch = Str::title((string) $type->name);
                $this->resetPage('inventoryPage');
            }
        } catch (Throwable $e) {
            Log::error('Error selecting asset type filter: ' . $e->getMessage());
            $this->dispatch('toast', message: 'UNABLE TO APPLY ASSET TYPE FILTER.', type: 'error');
        }
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->assetTypeFilter = 'all';
        $this->assetTypeSearch = '';
        $this->resetErrorBag();
        $this->resetPage('inventoryPage');
    }

    private function validateFilters(): void
    {
        $rules = [
            'search'          => ['nullable', 'string', 'max:100'],
            'assetTypeFilter' => ['required', 'string', 'max:50'],
            'assetTypeSearch' => ['nullable', 'string', 'max:100'],
        ];

        $messages = [
            'search.max'          => 'Search keyword cannot exceed 100 characters.',
            'assetTypeSearch.max' => 'Asset type search cannot exceed 100 characters.',
        ];

        $attributes = [
            'search'          => 'Inventory Search',
            'assetTypeFilter' => 'Asset Type Filter',
            'assetTypeSearch' => 'Asset Type Search',
        ];

        $this->validate($rules, $messages, $attributes);
    }

    private function baseAccessionsForCatalog(string $tableAlias = 'acc')
    {
        return Accession::from('accessions as ' . $tableAlias)
            ->join('acquisitions as acq', $tableAlias . '.acquisition_id', '=', 'acq.id')
            ->whereColumn('acq.catalog_id', 'catalogs.id');
    }

    private function getInventoryQuery(): Builder
    {
        $likeOperator = $this->likeOperator();
        $damagedConditions = ['minor damaged', 'minor damage', 'severe damaged', 'damaged'];
        $cleanSearch = $this->normalizeLower($this->search);
        $term = '%' . addcslashes($cleanSearch, '%_\\') . '%';

        $query = Catalog::query()
            ->with(['author', 'assetType'])
            ->select('catalogs.*')
            ->selectSub(
                $this->baseAccessionsForCatalog('acc_phys')->selectRaw('count(*)'),
                'accessioned_copies'
            )
            ->selectSub(
                $this->baseAccessionsForCatalog('acc_avail')->where('acc_avail.status', 'available')->selectRaw('count(*)'),
                'available_copies'
            )
            ->selectSub(
                $this->baseAccessionsForCatalog('acc_loan')->where('acc_loan.status', 'on loan')->selectRaw('count(*)'),
                'on_loan_copies'
            )
            ->selectSub(
                $this->baseAccessionsForCatalog('acc_stored')->where('acc_stored.status', 'stored')->selectRaw('count(*)'),
                'stored_copies'
            )
            ->selectSub(
                $this->baseAccessionsForCatalog('acc_maint')->where('acc_maint.status', 'under maintenance')->selectRaw('count(*)'),
                'maintenance_copies'
            )
            ->selectSub(
                $this->baseAccessionsForCatalog('acc_dmg')
                    ->where(function (Builder $sub) use ($damagedConditions): void {
                        $sub->whereIn('acc_dmg.condition', $damagedConditions)
                            ->orWhereIn('acc_dmg.status', $damagedConditions);
                    })
                    ->selectRaw('count(*)'),
                'damaged_copies'
            )
            ->selectSub(
                $this->baseAccessionsForCatalog('acc_lost')
                    ->where(function (Builder $sub): void {
                        $sub->whereIn('acc_lost.condition', ['lost', 'missing'])
                            ->orWhereIn('acc_lost.status', ['lost', 'missing']);
                    })
                    ->selectRaw('count(*)'),
                'lost_copies'
            )
            ->selectSub(
                $this->baseAccessionsForCatalog('acc_dump')
                    ->where(function (Builder $sub): void {
                        $sub->where('acc_dump.condition', 'dumped')
                            ->orWhere('acc_dump.status', 'dumped');
                    })
                    ->selectRaw('count(*)'),
                'dumped_copies'
            )
            ->selectSub(
                $this->baseAccessionsForCatalog('acc_batch')->selectRaw('count(distinct acc_batch.acquisition_id)'),
                'acquisition_batches'
            )
            ->selectSub(
                Acquisition::from('acquisitions as acq_sum')
                    ->whereColumn('acq_sum.catalog_id', 'catalogs.id')
                    ->selectRaw('coalesce(sum(acq_sum.quantity_received), 0)'),
                'total_received_quantity'
            );

        if ($this->assetTypeFilter !== 'all') {
            if (ctype_digit($this->assetTypeFilter)) {
                $query->where('catalogs.asset_type_id', (int) $this->assetTypeFilter);
            } else {
                $query->where('catalogs.asset_type_id', $this->assetTypeFilter);
            }
        }

        return $query
            ->when($cleanSearch !== '', function (Builder $q) use ($likeOperator, $term): void {
                $q->where(function (Builder $sub) use ($likeOperator, $term): void {
                    $sub->where('catalogs.title', $likeOperator, $term)
                        ->orWhere('catalogs.isbn_issn', $likeOperator, $term)
                        ->orWhereHas('author', fn (Builder $a) => $a->where('name', $likeOperator, $term))
                        ->orWhereHas('acquisitions.accessions', fn (Builder $acc) => $acc->where('call_number', $likeOperator, $term)
                            ->orWhere('accession_number', $likeOperator, $term));
                });
            })
            ->latest('catalogs.created_at');
    }

    private function getSystemStats(): array
    {
        $damagedConditions = ['minor damaged', 'minor damage', 'severe damaged', 'damaged'];
        $totalReceived = (int) Acquisition::query()->sum('quantity_received');
        $totalAccessioned = (int) Accession::query()->count();

        return [
            'total_accessioned'   => $totalAccessioned,
            'total_unaccessioned' => max(0, $totalReceived - $totalAccessioned),
            'total_available'     => Accession::query()->where('status', 'available')->count(),
            'total_on_loan'       => Accession::query()->where('status', 'on loan')->count(),
            'total_stored'        => Accession::query()->where('status', 'stored')->count(),
            'total_maintenance'   => Accession::query()->where('status', 'under maintenance')->count(),
            'total_damaged'       => Accession::query()->where(function (Builder $q) use ($damagedConditions): void {
                $q->whereIn('condition', $damagedConditions)
                    ->orWhereIn('status', $damagedConditions);
            })->count(),
            'total_lost'          => Accession::query()->where(function (Builder $q): void {
                $q->whereIn('condition', ['lost', 'missing'])
                    ->orWhereIn('status', ['lost', 'missing']);
            })->count(),
            'total_dumped'        => Accession::query()->where(function (Builder $q): void {
                $q->where('condition', 'dumped')
                    ->orWhere('status', 'dumped');
            })->count(),
        ];
    }

    public function exportExcel(): ?StreamedResponse
    {
        if (! $this->ensureAuthorized()) {
            return null;
        }

        $this->validateFilters();

        try {
            $filename = 'inventory-summary-' . now()->format('Y-m-d') . '.csv';
            $cleanSearch = $this->normalizeLower($this->search);

            $catalogs = $this->getInventoryQuery()->get();
            $stats = $this->getSystemStats();
            $searchFilterText = $cleanSearch !== ''
                ? Str::upper("TITLE/AUTHOR/ISBN/ACCESSION: '" . $cleanSearch . "'")
                : 'NONE (ALL APPLIED)';
            $assetTypeText = $this->assetTypeFilter === 'all'
                ? 'ALL'
                : Str::upper((string) (AssetType::query()->find($this->assetTypeFilter)?->name ?? 'UNKNOWN'));
            $generatedBy = Str::upper((string) (Auth::user()?->name ?? 'SYSTEM USER'));

            return response()->stream(function () use ($catalogs, $stats, $searchFilterText, $assetTypeText, $generatedBy): void {
                $file = fopen('php://output', 'w');
                fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

                fputcsv($file, ['BPS LIBRARY MANAGEMENT SYSTEM']);
                fputcsv($file, ['INVENTORY SUMMARY REPORT']);
                fputcsv($file, ['GENERATED ON: ' . Str::upper(now()->format('F d, Y h:i A')), '', '', '', '', '', '', '', '', 'GENERATED BY: ' . $generatedBy]);
                fputcsv($file, ['SEARCH FILTER: ' . $searchFilterText, '', '', '', '', '', '', '', '', 'ASSET TYPE FILTER: ' . $assetTypeText]);
                fputcsv($file, []);

                fputcsv($file, ['OVERVIEW STATISTICS']);
                fputcsv($file, ['TOTAL ACCESSIONED', 'TOTAL UNACCESSIONED', 'AVAILABLE', 'ON LOAN', 'STORED', 'MAINTENANCE', 'DAMAGED', 'LOST', 'DUMPED']);
                fputcsv($file, [
                    $stats['total_accessioned'],
                    $stats['total_unaccessioned'],
                    $stats['total_available'],
                    $stats['total_on_loan'],
                    $stats['total_stored'],
                    $stats['total_maintenance'],
                    $stats['total_damaged'],
                    $stats['total_lost'],
                    $stats['total_dumped'],
                ]);
                fputcsv($file, []);

                fputcsv($file, ['TITLE', 'AUTHOR', 'ASSET TYPE', 'TOTAL STOCK', 'ACCESSIONED', 'UNACCESSIONED', 'AVAILABLE', 'ON LOAN', 'STORED', 'MAINTENANCE', 'DUMPED', 'DAMAGED', 'LOST', 'BATCHES']);

                foreach ($catalogs as $catalog) {
                    $accessionedCopies = (int) ($catalog->accessioned_copies ?? 0);
                    $receivedQty = (int) ($catalog->total_received_quantity ?? 0);
                    $totalStock = max($receivedQty, $accessionedCopies);
                    $unaccessionedCopies = max(0, $totalStock - $accessionedCopies);

                    fputcsv($file, [
                        Str::upper(html_entity_decode(strip_tags((string) $catalog->title . ($catalog->isbn_issn ? ' (ISBN: ' . $catalog->isbn_issn . ')' : '')))),
                        Str::upper(html_entity_decode(strip_tags((string) ($catalog->author?->name ?? 'UNKNOWN AUTHOR')))),
                        Str::upper(html_entity_decode(strip_tags((string) ($catalog->assetType?->name ?? 'STANDARD')))),
                        $totalStock,
                        $accessionedCopies,
                        $unaccessionedCopies,
                        $catalog->available_copies,
                        $catalog->on_loan_copies,
                        $catalog->stored_copies,
                        $catalog->maintenance_copies,
                        $catalog->dumped_copies,
                        $catalog->damaged_copies,
                        $catalog->lost_copies,
                        $catalog->acquisition_batches,
                    ]);
                }

                fclose($file);
            }, 200, [
                'Content-type'        => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename={$filename}",
                'Pragma'              => 'no-cache',
                'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
                'Expires'             => '0',
            ]);
        } catch (Throwable $e) {
            Log::error('Error exporting inventory CSV: ' . $e->getMessage(), [
                'exception' => get_class($e),
                'file'      => $e->getFile(),
                'line'      => $e->getLine(),
            ]);
            $this->dispatch('toast', message: 'UNABLE TO EXPORT INVENTORY CSV REPORT.', type: 'error');

            return null;
        }
    }

    public function exportPdf(): void
    {
        if (! $this->ensureAuthorized()) {
            return;
        }

        $this->validateFilters();

        try {
            @set_time_limit(120);
            if (function_exists('ini_set')) {
                @ini_set('memory_limit', '512M');
            }

            $cleanSearch = $this->normalizeLower($this->search);
            $catalogs = $this->getInventoryQuery()->get();
            $stats = $this->getSystemStats();

            $searchFilterText = $cleanSearch !== ''
                ? "Title/Author/ISBN/Accession: '" . $cleanSearch . "'"
                : 'All';

            $assetTypeText = $this->assetTypeFilter === 'all'
                ? 'All'
                : (string) (AssetType::query()->find($this->assetTypeFilter)?->name ?? 'Unknown');

            $generatedAt = now()->format('Y-m-d H:i');
            $generatedBy = (string) (Auth::user()?->name ?? 'System User');

            $viewName = view()->exists('pdf.inventory-report')
                ? 'pdf.inventory-report'
                : 'pdf.inventory-summary';

            $pdf = Pdf::loadView($viewName, [
                'catalogs'        => $catalogs,
                'stats'           => $stats,
                'search'          => $searchFilterText,
                'assetTypeFilter' => $assetTypeText,
                'generatedAt'     => $generatedAt,
                'generatedBy'     => $generatedBy,
            ])->setPaper('a4', 'landscape');

            $filename = 'inventory-report-' . now()->format('Y-m-d_H-i-s') . '.pdf';
            $relativePath = 'exports/pdf/' . (string) Auth::id() . '/' . Str::uuid() . '.pdf';

            Storage::disk('local')->put($relativePath, $pdf->output());

            $downloadUrl = URL::temporarySignedRoute(
                'reports.inventory-pdf.download',
                now()->addMinutes(5),
                [
                    'path' => base64_encode($relativePath),
                    'name' => $filename,
                ]
            );

            $this->dispatch('download-pdf', url: $downloadUrl);
            $this->dispatch('toast', message: 'INVENTORY PDF REPORT READY FOR DOWNLOAD.', type: 'success');
        } catch (Throwable $e) {
            Log::error('Error exporting inventory PDF: ' . $e->getMessage(), [
                'exception' => get_class($e),
                'file'      => $e->getFile(),
                'line'      => $e->getLine(),
            ]);
            $this->dispatch('toast', message: 'UNABLE TO EXPORT INVENTORY PDF REPORT.', type: 'error');
        }
    }

    public function render(): View
    {
        $catalogs = new ConcreteLengthAwarePaginator(collect(), 0, $this->perPage, 1, [
            'pageName' => 'inventoryPage',
        ]);
        $assetTypes = new Collection();
        $stats = [
            'total_accessioned'   => 0,
            'total_unaccessioned' => 0,
            'total_available'     => 0,
            'total_on_loan'       => 0,
            'total_stored'        => 0,
            'total_maintenance'   => 0,
            'total_damaged'       => 0,
            'total_lost'          => 0,
            'total_dumped'        => 0,
        ];

        try {
            $catalogs = $this->getInventoryQuery()->paginate($this->perPage, ['*'], 'inventoryPage');
            $assetTypes = AssetType::query()->orderBy('name')->get();
            $stats = $this->getSystemStats();
        } catch (Throwable $e) {
            Log::error('Error loading inventory management data: ' . $e->getMessage());
            $this->dispatch('toast', message: 'UNABLE TO LOAD INVENTORY SUMMARY DATA.', type: 'error');
        }

        return view('livewire.inventory-management', [
            'catalogs'   => $catalogs,
            'assetTypes' => $assetTypes,
            'stats'      => $stats,
        ]);
    }
}
