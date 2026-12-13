<?php // app/Livewire/Accessions.php

namespace App\Livewire;

use App\Exports\AccessionNumberExcelExport;
use App\Exports\AccessionsExcelExport;
use App\Livewire\Helpers\SanitizesInputs;
use App\Models\Accession;
use App\Models\Acquisition;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

#[Layout('components.layouts.app')]
#[Title('Accessions')]
class Accessions extends Component
{
    use WithPagination, SanitizesInputs;

    public string $search = '';
    public string $statusFilter = '';
    public int $perPage = 10;

    public bool $showModal = false;
    public bool $showDeleteModal = false;
    public bool $showExportModal = false;
    public bool $showBulkUpdateModal = false;
    public ?int $accessionIdBeingEdited = null;
    public ?int $accessionIdBeingDeleted = null;

    public ?string $exportStartAccession = null;
    public ?string $exportEndAccession = null;

    public ?int $acquisition_id = null;
    public string $accession_number = '';
    public string $condition = 'new';
    public string $status = 'stored';
    public ?string $remarks = null;

    public ?int $bulkAcquisitionId = null;
    public array $selectedAccessionIds = [];
    public string $bulkCondition = 'new';
    public string $bulkStatus = 'stored';
    public ?string $bulkRemarks = null;

    private const ALLOWED_CONDITIONS = [
        'new',
        'good',
        'minor damaged',
        'severe damaged',
        'lost',
        'missing',
    ];

    private const ALLOWED_STATUSES = [
        'available',
        'on loan',
        'stored',
        'under maintenance',
        'dumped',
    ];

    protected function rules(): array
    {
        $rules = [
            'acquisition_id' => ['required', 'exists:acquisitions,id'],
            'condition'      => ['required', 'string', Rule::in(self::ALLOWED_CONDITIONS)],
            'status'         => ['required', 'string', Rule::in(self::ALLOWED_STATUSES)],
            'remarks'        => ['nullable', 'string', 'max:1000'],
        ];

        if ($this->accessionIdBeingEdited) {
            $rules['accession_number'] = [
                'required',
                'string',
                'max:100',
                Rule::unique('accessions', 'accession_number')->ignore($this->accessionIdBeingEdited),
            ];
        }

        return $rules;
    }

    protected function attributes(): array
    {
        return [
            'acquisition_id'       => 'acquisition batch',
            'accession_number'     => 'accession number',
            'condition'            => 'item condition',
            'status'               => 'item status',
            'remarks'              => 'remarks',
            'bulkAcquisitionId'    => 'acquisition batch',
            'selectedAccessionIds' => 'selected accessions',
            'bulkCondition'        => 'bulk condition',
            'bulkStatus'           => 'bulk status',
            'bulkRemarks'          => 'bulk remarks',
            'exportStartAccession' => 'start accession number',
            'exportEndAccession'   => 'end accession number',
        ];
    }

    private function ensureAuthorized(): bool
    {
        if (! Auth::check()) {
            $this->dispatch('toast', message: 'Your session has expired. Please log in again.', type: 'error');

            return false;
        }

        $user = Auth::user();
        if (method_exists($user, 'hasAnyRole') && ! $user->hasAnyRole(['admin', 'super-admin', 'librarian', 'staff'])) {
            $this->dispatch('toast', message: 'You are not authorized to perform this action.', type: 'error');

            return false;
        }

        return true;
    }

    public function getRemainingQty(): int
    {
        if (! $this->acquisition_id) {
            return 0;
        }

        $acquisition = Acquisition::find($this->acquisition_id);
        if (! $acquisition) {
            return 0;
        }

        $existingCount = Accession::where('acquisition_id', $this->acquisition_id)
            ->when($this->accessionIdBeingEdited, fn ($q) => $q->where('id', '!=', $this->accessionIdBeingEdited))
            ->count();

        return max(0, (int) $acquisition->quantity_received - $existingCount);
    }

    #[Computed]
    public function selectedAcquisition(): ?Acquisition
    {
        if (! $this->acquisition_id) {
            return null;
        }

        return Acquisition::with([
            'catalog.author',
            'catalog.publisher',
            'catalog.generalReference',
            'catalog.assetType',
            'vendor',
        ])->find($this->acquisition_id);
    }

    #[Computed]
    public function bulkSelectedAccessions()
    {
        if (! $this->bulkAcquisitionId) {
            return collect();
        }

        return Accession::where('acquisition_id', $this->bulkAcquisitionId)
            ->orderBy('accession_number', 'asc')
            ->get();
    }

    #[Computed]
    public function accessions()
    {
        return $this->getFilteredAccessionsQuery('asc')->paginate($this->perPage);
    }

    public function updatedBulkAcquisitionId($value): void
    {
        $this->selectedAccessionIds = [];
        if ($value) {
            $this->selectedAccessionIds = Accession::where('acquisition_id', $value)
                ->where('status', '!=', 'on loan')
                ->pluck('id')
                ->map(fn ($id) => (string) $id)
                ->toArray();
        }
    }

    public function selectAllBulkItems(): void
    {
        if (! $this->bulkAcquisitionId) {
            return;
        }

        $this->selectedAccessionIds = Accession::where('acquisition_id', $this->bulkAcquisitionId)
            ->where('status', '!=', 'on loan')
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->toArray();
    }

    public function deselectAllBulkItems(): void
    {
        $this->selectedAccessionIds = [];
    }

    public function updatedAcquisitionId($value): void
    {
        if ($this->accessionIdBeingEdited) {
            return;
        }

        if ($value) {
            $latestCopy = Accession::where('acquisition_id', (int) $value)
                ->get()
                ->map(function ($item) {
                    preg_match('/-(\d+)$/', (string) $item->accession_number, $matches);

                    return isset($matches[1]) ? (int) $matches[1] : 0;
                })
                ->max() ?? 0;

            $this->accession_number = Str::lower($this->generateAccessionNumber((int) $value, $latestCopy + 1));
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage($value): void
    {
        $allowed = [10, 25, 50];
        $this->perPage = in_array((int) $value, $allowed, true) ? (int) $value : 10;
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        if (! $this->ensureAuthorized()) {
            return;
        }

        $this->resetValidation();
        $this->reset([
            'acquisition_id',
            'accession_number',
            'condition',
            'status',
            'remarks',
            'accessionIdBeingEdited',
        ]);

        $this->condition = 'new';
        $this->status = 'stored';
        $this->showModal = true;
    }

    public function openBulkUpdateModal(): void
    {
        if (! $this->ensureAuthorized()) {
            return;
        }

        $this->resetValidation();
        $this->reset(['bulkAcquisitionId', 'selectedAccessionIds', 'bulkCondition', 'bulkStatus', 'bulkRemarks']);
        $this->bulkCondition = 'new';
        $this->bulkStatus = 'stored';
        $this->showBulkUpdateModal = true;
    }

    private function generateAccessionNumber(int $acquisitionId, int $specificCopyNum): string
    {
        $year = date('Y');
        $batchStr = str_pad((string) $acquisitionId, 3, '0', STR_PAD_LEFT);
        $copyStr = str_pad((string) $specificCopyNum, 2, '0', STR_PAD_LEFT);

        return Str::lower("acc-{$year}-{$batchStr}-{$copyStr}");
    }

    public function openEditModal(Accession $accession): void
    {
        if (! $this->ensureAuthorized()) {
            return;
        }

        $this->resetValidation();
        $this->accessionIdBeingEdited = $accession->id;
        $this->acquisition_id = $accession->acquisition_id;
        $this->accession_number = Str::lower((string) $accession->accession_number);
        $this->condition = Str::lower((string) $accession->condition);
        $this->status = Str::lower((string) $accession->status);
        $this->remarks = $accession->remarks !== null ? Str::title((string) $accession->remarks) : null;
        $this->showModal = true;
    }

    public function saveAccession(): void
    {
        if (! $this->ensureAuthorized()) {
            return;
        }

        $fields = ['accession_number', 'remarks'];
        $this->cleanFields($fields);

        $this->accession_number = Str::lower(trim($this->accession_number));
        $this->condition = Str::lower(trim($this->condition));
        $this->status = Str::lower(trim($this->status));
        $this->remarks = $this->remarks !== null && trim($this->remarks) !== ''
            ? Str::lower(trim($this->remarks))
            : null;

        $validated = $this->validate($this->rules(), [], $this->attributes());

        try {
            if ($this->accessionIdBeingEdited) {
                DB::transaction(function () use ($validated): void {
                    $accession = Accession::where('id', $this->accessionIdBeingEdited)->lockForUpdate()->firstOrFail();

                    if ($accession->status === 'on loan') {
                        throw ValidationException::withMessages([
                            'status' => 'Cannot edit status/condition while item is currently on loan.',
                        ]);
                    }

                    $accession->update([
                        'acquisition_id'   => (int) $validated['acquisition_id'],
                        'accession_number' => Str::lower(trim((string) ($validated['accession_number'] ?? $accession->accession_number))),
                        'condition'        => Str::lower((string) $validated['condition']),
                        'status'           => Str::lower((string) $validated['status']),
                        'remarks'          => isset($validated['remarks']) && trim((string) $validated['remarks']) !== ''
                            ? Str::lower(trim((string) $validated['remarks']))
                            : null,
                    ]);
                });

                $message = 'Accession record updated successfully.';
            } else {
                DB::transaction(function () use ($validated): void {
                    $acquisition = Acquisition::where('id', (int) $validated['acquisition_id'])->lockForUpdate()->firstOrFail();

                    $existingCount = Accession::where('acquisition_id', $acquisition->id)->count();
                    $remainingQty = max(0, (int) $acquisition->quantity_received - $existingCount);

                    if ($remainingQty <= 0) {
                        throw ValidationException::withMessages([
                            'acquisition_id' => 'All received items for this acquisition have already been accessioned.',
                        ]);
                    }

                    $latestCopy = Accession::where('acquisition_id', $acquisition->id)
                        ->get()
                        ->map(function ($item) {
                            preg_match('/-(\d+)$/', (string) $item->accession_number, $matches);

                            return isset($matches[1]) ? (int) $matches[1] : 0;
                        })
                        ->max() ?? 0;

                    $nextCopyNum = $latestCopy + 1;

                    for ($i = 0; $i < $remainingQty; $i++) {
                        $accessionNumber = $this->generateAccessionNumber($acquisition->id, $nextCopyNum);

                        while (Accession::where('accession_number', $accessionNumber)->exists()) {
                            $nextCopyNum++;
                            $accessionNumber = $this->generateAccessionNumber($acquisition->id, $nextCopyNum);
                        }

                        Accession::create([
                            'acquisition_id'   => $acquisition->id,
                            'accession_number' => $accessionNumber,
                            'condition'        => Str::lower((string) $validated['condition']),
                            'status'           => Str::lower((string) $validated['status']),
                            'remarks'          => isset($validated['remarks']) && trim((string) $validated['remarks']) !== ''
                                ? Str::lower(trim((string) $validated['remarks']))
                                : null,
                        ]);

                        $nextCopyNum++;
                    }
                });

                $message = 'Successfully generated all remaining accession barcodes for this acquisition.';
            }

            $this->showModal = false;
            $this->dispatch('toast', message: $message, type: 'success');
        } catch (UniqueConstraintViolationException $e) {
            Log::warning('Accession number collision handled automatically for ACQ #' . $this->acquisition_id, ['error' => $e->getMessage()]);
            $this->dispatch('toast', message: 'A barcode collision was detected. Please try clicking generate again.', type: 'error');
        } catch (ValidationException $e) {
            $firstError = collect($e->errors())->flatten()->first();
            $this->dispatch('toast', message: $firstError ?? 'Please check the form for errors.', type: 'error');
            throw $e;
        } catch (Throwable $e) {
            Log::error('Error saving accession: ' . $e->getMessage());
            $this->dispatch('toast', message: 'An unexpected error occurred while saving.', type: 'error');
        }
    }

    public function bulkUpdateAccessions(): void
    {
        if (! $this->ensureAuthorized()) {
            return;
        }

        $validated = $this->validate([
            'bulkAcquisitionId'      => ['required', 'exists:acquisitions,id'],
            'selectedAccessionIds'   => ['required', 'array', 'min:1'],
            'selectedAccessionIds.*' => ['exists:accessions,id'],
            'bulkCondition'          => ['required', 'string', Rule::in(self::ALLOWED_CONDITIONS)],
            'bulkStatus'             => ['required', 'string', Rule::in(self::ALLOWED_STATUSES)],
            'bulkRemarks'            => ['nullable', 'string', 'max:1000'],
        ], [], $this->attributes());

        try {
            DB::transaction(function () use ($validated): void {
                $appendedRemark = Str::lower(trim((string) ($validated['bulkRemarks'] ?? '')));
                $targetCondition = Str::lower((string) $validated['bulkCondition']);
                $targetStatus = Str::lower((string) $validated['bulkStatus']);

                Accession::whereIn('id', $validated['selectedAccessionIds'])
                    ->where('status', '!=', 'on loan')
                    ->lockForUpdate()
                    ->get()
                    ->each(function (Accession $accession) use ($appendedRemark, $targetCondition, $targetStatus): void {
                        $remarks = $accession->remarks ? Str::lower((string) $accession->remarks) : null;

                        if ($appendedRemark !== '') {
                            $remarks = $remarks
                                ? $remarks . ' | ' . $appendedRemark
                                : $appendedRemark;
                        }

                        $accession->update([
                            'condition' => $targetCondition,
                            'status'    => $targetStatus,
                            'remarks'   => $remarks,
                        ]);
                    });
            });

            $this->showBulkUpdateModal = false;
            $this->reset(['bulkAcquisitionId', 'selectedAccessionIds', 'bulkCondition', 'bulkStatus', 'bulkRemarks']);
            $this->dispatch('toast', message: 'Selected accession items updated successfully.', type: 'success');
        } catch (Throwable $e) {
            Log::error('Bulk update failed: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Failed to bulk update accession items.', type: 'error');
        }
    }

    public function confirmDelete(int $id): void
    {
        if (! $this->ensureAuthorized()) {
            return;
        }

        $accession = Accession::find($id);
        if ($accession && $accession->status === 'on loan') {
            $this->dispatch('toast', message: 'Cannot delete an item that is currently on loan.', type: 'error');

            return;
        }
        $this->accessionIdBeingDeleted = $id;
        $this->showDeleteModal = true;
    }

    public function deleteAccession(): void
    {
        if (! $this->ensureAuthorized()) {
            return;
        }

        if ($this->accessionIdBeingDeleted) {
            try {
                DB::transaction(function (): void {
                    $accession = Accession::where('id', $this->accessionIdBeingDeleted)->lockForUpdate()->first();
                    if ($accession) {
                        if ($accession->status === 'on loan') {
                            throw ValidationException::withMessages([
                                'delete' => 'Deletion blocked: Item is currently checked out.',
                            ]);
                        }
                        $accession->delete();
                    }
                });

                $this->dispatch('toast', message: 'Accession item deleted successfully.', type: 'success');
            } catch (ValidationException $e) {
                $firstError = collect($e->errors())->flatten()->first();
                $this->dispatch('toast', message: $firstError ?? 'Deletion blocked.', type: 'error');
            } catch (QueryException|Throwable $e) {
                Log::error('Error deleting accession: ' . $e->getMessage());
                $this->dispatch('toast', message: 'Cannot delete: Item is referenced by circulation records.', type: 'error');
            }
        }
        $this->showDeleteModal = false;
        $this->accessionIdBeingDeleted = null;
    }

    private function getFilteredAccessionsQuery(string $orderBy = 'asc'): Builder
    {
        $driver = DB::connection()->getDriverName();
        $likeOperator = $driver === 'pgsql' ? 'ilike' : 'like';
        $searchTerm = Str::lower(trim($this->search));

        return Accession::query()
            ->with([
                'acquisition.vendor',
                'acquisition.catalog.author',
                'acquisition.catalog.publisher',
                'acquisition.catalog.generalReference',
                'acquisition.catalog.assetType',
            ])
            ->when($searchTerm !== '', function (Builder $query) use ($likeOperator, $searchTerm): void {
                $query->where(function (Builder $q) use ($likeOperator, $searchTerm): void {
                    $q->where('accession_number', $likeOperator, "%{$searchTerm}%")
                        ->orWhereHas('acquisition.catalog', fn (Builder $sub) => $sub->where('title', $likeOperator, "%{$searchTerm}%"));
                });
            })
            ->when($this->statusFilter !== '', fn (Builder $q) => $q->where('status', Str::lower($this->statusFilter)))
            ->orderBy('accession_number', $orderBy);
    }

    public function exportExcel(): ?BinaryFileResponse
    {
        if (! $this->ensureAuthorized()) {
            return null;
        }

        try {
            return Excel::download(
                new AccessionsExcelExport(Str::lower(trim($this->search)), Str::lower($this->statusFilter)),
                'accessions-report-' . now()->format('Y-m-d_His') . '.xlsx'
            );
        } catch (Throwable $e) {
            Log::error('Error exporting accessions Excel: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Unable to export Excel report right now.', type: 'error');

            return null;
        }
    }

    public function openExportModal(): void
    {
        if (! $this->ensureAuthorized()) {
            return;
        }

        $this->resetValidation();
        $this->exportStartAccession = null;
        $this->exportEndAccession = null;
        $this->showExportModal = true;
    }

    public function exportAccessionNumbers(): ?BinaryFileResponse
    {
        if (! $this->ensureAuthorized()) {
            return null;
        }

        $validated = $this->validate([
            'exportStartAccession' => ['nullable', 'string', 'max:100'],
            'exportEndAccession'   => ['nullable', 'string', 'max:100'],
        ], [], $this->attributes());

        $this->showExportModal = false;

        try {
            return Excel::download(
                new AccessionNumberExcelExport(
                    Str::lower(trim($this->search)),
                    Str::lower($this->statusFilter),
                    isset($validated['exportStartAccession']) && trim((string) $validated['exportStartAccession']) !== ''
                        ? Str::lower(trim((string) $validated['exportStartAccession']))
                        : null,
                    isset($validated['exportEndAccession']) && trim((string) $validated['exportEndAccession']) !== ''
                        ? Str::lower(trim((string) $validated['exportEndAccession']))
                        : null,
                ),
                'niimbot-accessions-' . now()->format('Y-m-d_His') . '.xlsx'
            );
        } catch (Throwable $e) {
            Log::error('Error exporting accession numbers: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Unable to export accession numbers right now.', type: 'error');

            return null;
        }
    }

    public function exportPdf(): ?StreamedResponse
    {
        if (! $this->ensureAuthorized()) {
            return null;
        }

        try {
            $accessions = $this->getFilteredAccessionsQuery('asc')->get();

            $pdf = Pdf::loadView('pdf.accessions-report', [
                'accessions' => $accessions,
                'filters'    => [
                    'search' => Str::lower(trim($this->search)),
                    'status' => Str::lower($this->statusFilter),
                ],
                'date'       => now()->format('F j, Y g:i A'),
            ])->setPaper('a4', 'landscape');

            return response()->streamDownload(
                static fn () => print($pdf->output()),
                'accessions-report-' . now()->format('Y-m-d_His') . '.pdf'
            );
        } catch (Throwable $e) {
            Log::error('Error exporting accessions PDF: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Unable to export PDF report right now.', type: 'error');

            return null;
        }
    }

    public function render(): View
    {
        return view('livewire.accessions', [
            'acquisitions' => Acquisition::with([
                'vendor',
                'catalog.author',
                'catalog.publisher',
                'catalog.generalReference',
                'catalog.assetType',
            ])->whereIn('status', ['partial', 'delivered'])->latest()->get(),
            'accessionedAcquisitions' => Acquisition::has('accessions')
                ->with(['catalog.author', 'accessions'])
                ->latest()
                ->get(),
        ]);
    }
}