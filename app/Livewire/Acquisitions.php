<?php // app/Livewire/Acquisitions.php

namespace App\Livewire;

use App\Exports\AcquisitionsExcelExport;
use App\Livewire\Helpers\SanitizesInputs;
use App\Models\Accession;
use App\Models\Acquisition;
use App\Models\Catalog;
use App\Models\Vendor;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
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
#[Title('Acquisitions')]
class Acquisitions extends Component
{
    use SanitizesInputs, WithPagination;

    public int $perPage = 10;

    public ?string $acquisition_number = null;
    public string $transaction_number = '';
    public string $status = 'pending';
    public string $delivery_type = 'purchase';
    public ?int $vendor_id = null;
    public ?int $catalog_id = null;
    public int $quantity_ordered = 1;
    public int $quantity_received = 0;
    public ?float $unit_cost = 50.0;
    public ?string $delivery_date = null;
    public ?string $received_date = null;
    public ?string $remarks = null;

    public string $search = '';
    public bool $showModal = false;
    public bool $showDeleteModal = false;
    public bool $showAccessionsModal = false;
    public ?Acquisition $viewingAcquisition = null;
    public ?int $acquisitionIdBeingEdited = null;
    public ?int $acquisitionIdBeingDeleted = null;

    private function ensureAuthorized(): bool
    {
        if (! Auth::check()) {
            $this->dispatch('toast', message: 'Your session has expired. Please log in again.', type: 'error');

            return false;
        }

        $user = Auth::user();
        $allowedRoles = ['admin', 'super-admin', 'librarian'];

        $hasAccess = method_exists($user, 'hasAnyRole')
            ? $user->hasAnyRole($allowedRoles)
            : in_array(Str::lower((string) ($user->role ?? '')), $allowedRoles, true);

        if (! $hasAccess) {
            $this->dispatch('toast', message: 'You are not authorized to perform this action.', type: 'error');

            return false;
        }

        return true;
    }

    private function likeOperator(): string
    {
        return DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
    }

    private function notLikeOperator(): string
    {
        return DB::connection()->getDriverName() === 'pgsql' ? 'not ilike' : 'not like';
    }

    private function normalizeLower(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $clean = trim(mb_convert_encoding(strip_tags($value), 'UTF-8', 'UTF-8'));

        return $clean === '' ? null : Str::lower($clean);
    }

    private function vendorRoleColumn(): ?string
    {
        foreach (['type', 'category', 'vendor_type', 'partner_type', 'role'] as $col) {
            if (Schema::hasColumn('vendors', $col)) {
                return $col;
            }
        }

        return null;
    }

    private function applyDeliveryTypeFilterToVendors(Builder $query, string $deliveryType): Builder
    {
        $roleCol = $this->vendorRoleColumn();
        $op = $this->likeOperator();

        if ($roleCol !== null) {
            $targets = $deliveryType === 'donation'
                ? ['donor', 'donors', 'donation', 'donations']
                : ['supplier', 'suppliers', 'vendor', 'vendors', 'purchase', 'purchases'];

            return $query->where(function (Builder $q) use ($roleCol, $op, $targets): void {
                foreach ($targets as $idx => $term) {
                    $method = $idx === 0 ? 'where' : 'orWhere';
                    $q->{$method}($roleCol, $op, '%' . $term . '%');
                }
            });
        }

        if ($deliveryType === 'donation') {
            return $query->where(function (Builder $q) use ($op): void {
                $q->where('company_name', $op, '%donor%')
                    ->orWhere('company_name', $op, '%donation%')
                    ->orWhere('company_name', $op, '%foundation%')
                    ->orWhere('company_name', $op, '%benefactor%');
            });
        }

        $notOp = $this->notLikeOperator();

        return $query->where(function (Builder $q) use ($notOp): void {
            $q->where('company_name', $notOp, '%donor%')
                ->where('company_name', $notOp, '%donation%');
        });
    }

    private function validationRules(string $deliveryType = 'purchase'): array
    {
        $unitCostRules = $deliveryType === 'donation'
            ? ['required', 'numeric', 'min:0', 'max:99999999.99']
            : ['required', 'numeric', 'min:50', 'max:99999999.99'];

        return [
            'transaction_number' => ['required', 'string', 'min:1', 'max:50'],
            'delivery_type'      => ['required', 'string', 'in:purchase,donation'],
            'status'             => ['required', 'string', 'in:pending,partial,delivered'],
            'vendor_id'          => ['required', 'integer', 'exists:vendors,id'],
            'catalog_id'         => ['required', 'integer', 'exists:catalogs,id'],
            'quantity_ordered'   => [
                'required',
                'integer',
                'min:1',
                'max:1000',
                function ($attribute, $value, $fail): void {
                    if ($this->acquisitionIdBeingEdited) {
                        $accessionedCount = Accession::query()
                            ->where('acquisition_id', $this->acquisitionIdBeingEdited)
                            ->count();

                        if ((int) $value < $accessionedCount) {
                            $fail("Ordered quantity cannot be lower than {$accessionedCount} because that many items have already been accessioned.");
                        }
                    }
                },
            ],
            'quantity_received'  => [
                'required',
                'integer',
                'min:0',
                'lte:quantity_ordered',
                function ($attribute, $value, $fail): void {
                    if ($this->acquisitionIdBeingEdited) {
                        $accessionedCount = Accession::query()
                            ->where('acquisition_id', $this->acquisitionIdBeingEdited)
                            ->count();

                        if ((int) $value < $accessionedCount) {
                            $fail("Received quantity cannot be lower than {$accessionedCount} because that many items have already been accessioned.");
                        }
                    }
                },
            ],
            'unit_cost'          => $unitCostRules,
            'delivery_date'      => ['required', 'date', 'after_or_equal:today', 'before_or_equal:' . now()->addMonths(2)->format('Y-m-d')],
            'received_date'      => ['nullable', 'date', 'before_or_equal:today', 'required_if:status,delivered,partial'],
            'remarks'            => ['nullable', 'string'],
        ];
    }

    private function validationMessages(): array
    {
        return [
            'transaction_number.max'        => 'Transaction number must not exceed 50 characters.',
            'delivery_type.in'              => 'Selected delivery type must be either purchase or donation.',
            'quantity_received.lte'         => 'Received quantity cannot exceed ordered quantity.',
            'unit_cost.min'                 => 'Unit cost for a purchase must be at least ₱50.00.',
            'delivery_date.required'        => 'Expected delivery date is required.',
            'delivery_date.after_or_equal'  => 'The expected delivery date must be today or a future date.',
            'delivery_date.before_or_equal' => 'The expected delivery date cannot be more than 2 months from today.',
            'received_date.required_if'     => 'Received date is required when the acquisition is marked as delivered or partial.',
        ];
    }

    private function validationAttributes(): array
    {
        return [
            'transaction_number' => 'Transaction / Invoice #',
            'delivery_type'      => 'Delivery Type',
            'status'             => 'Fulfillment Status',
            'vendor_id'          => $this->delivery_type === 'donation' ? 'Donor' : 'Supplier',
            'catalog_id'         => 'Catalog Item',
            'quantity_ordered'   => 'Quantity Ordered',
            'quantity_received'  => 'Quantity Received',
            'unit_cost'          => 'Unit Cost',
            'delivery_date'      => 'Expected Delivery Date',
            'received_date'      => 'Received Date',
            'remarks'            => 'Remarks',
        ];
    }

    public function updatedVendorId($value): void
    {
        if ($this->acquisitionIdBeingEdited) {
            return;
        }
        $this->vendor_id = blank($value) ? null : (int) $value;
    }

    public function updatedCatalogId($value): void
    {
        if ($this->acquisitionIdBeingEdited) {
            return;
        }
        $this->catalog_id = blank($value) ? null : (int) $value;
    }

    public function updatedDeliveryType($value): void
    {
        if ($this->acquisitionIdBeingEdited) {
            return;
        }

        $normalizedType = $this->normalizeLower((string) $value) ?? 'purchase';
        $this->delivery_type = $normalizedType;
        $this->vendor_id = null;

        if ($normalizedType === 'donation') {
            $this->unit_cost = 0.0;
        } elseif ($this->unit_cost === null || (float) $this->unit_cost < 50.0) {
            $this->unit_cost = 50.0;
        }
    }

    public function updatedUnitCost($value): void
    {
        if ($this->normalizeLower($this->delivery_type) === 'donation') {
            $this->unit_cost = 0.0;

            return;
        }

        $this->unit_cost = ($value === '' || $value === null) ? null : (float) $value;
    }

    public function updatedQuantityOrdered($value): void
    {
        $ordered = max(1, (int) $value);
        $received = (int) $this->quantity_received;

        if ($received === 0) {
            $this->status = 'pending';
        } elseif ($received < $ordered) {
            $this->status = 'partial';
        } else {
            $this->status = 'delivered';
            $this->received_date = $this->received_date ?? now()->format('Y-m-d');
        }
    }

    public function updatedQuantityReceived($value): void
    {
        $received = (int) $value;
        $ordered = (int) $this->quantity_ordered;

        if ($received === 0) {
            $this->status = 'pending';
        } elseif ($received < $ordered) {
            $this->status = 'partial';
        } else {
            $this->status = 'delivered';
            $this->received_date = $this->received_date ?? now()->format('Y-m-d');
        }
    }

    public function updatedSearch(): void
    {
        $this->search = $this->normalizeLower($this->search) ?? '';
        $this->resetPage('acquisitionsPage');
    }

    public function updatedPerPage($value): void
    {
        $allowed = [10, 25, 50];
        $this->perPage = in_array((int) $value, $allowed, true) ? (int) $value : 10;
        $this->resetPage('acquisitionsPage');
    }

    #[Computed]
    public function selectedVendor(): ?Vendor
    {
        return $this->vendor_id ? Vendor::query()->find($this->vendor_id) : null;
    }

    #[Computed]
    public function selectedCatalog(): ?Catalog
    {
        return $this->catalog_id
            ? Catalog::query()->with(['author', 'assetType', 'publisher', 'generalReference'])->find($this->catalog_id)
            : null;
    }

    #[Computed]
    public function vendors()
    {
        try {
            $deliveryType = $this->normalizeLower($this->delivery_type) ?? 'purchase';
            $columns = [
                'id',
                'company_name',
                'contact_first_name',
                'contact_middle_name',
                'contact_last_name',
                'contact_email',
                'contact_number',
                'company_address',
            ];

            $roleCol = $this->vendorRoleColumn();
            if ($roleCol !== null && ! in_array($roleCol, $columns, true)) {
                $columns[] = $roleCol;
            }

            $results = $this->applyDeliveryTypeFilterToVendors(Vendor::query(), $deliveryType)
                ->orderBy('company_name')
                ->get($columns);

            if ($results->isEmpty() && $roleCol === null) {
                $results = Vendor::query()->orderBy('company_name')->get($columns);
            }

            return $results;
        } catch (Throwable $e) {
            Log::error('Error loading vendors for acquisitions: ' . $e->getMessage());

            return collect();
        }
    }

    #[Computed]
    public function catalogs()
    {
        try {
            return Catalog::query()
                ->with(['author', 'assetType', 'publisher', 'generalReference'])
                ->orderBy('title')
                ->get();
        } catch (Throwable $e) {
            Log::error('Error loading catalogs for acquisitions: ' . $e->getMessage());

            return collect();
        }
    }

    #[Computed]
    public function calculatedTotalCost(): float
    {
        if ($this->normalizeLower($this->delivery_type) === 'donation') {
            return 0.0;
        }

        $qty = (int) ($this->quantity_ordered ?? 0);
        $cost = (float) ($this->unit_cost ?? 0);

        return round($qty * $cost, 2);
    }

    public function openCreateModal(): void
    {
        if (! $this->ensureAuthorized()) {
            return;
        }

        try {
            $this->resetValidation();
            $this->resetForm();

            $this->acquisition_number = $this->generateAcquisitionNumber();
            $this->delivery_type = 'purchase';
            $this->status = 'pending';
            $this->quantity_ordered = 1;
            $this->quantity_received = 0;
            $this->unit_cost = 50.0;
            $this->delivery_date = now()->format('Y-m-d');
            $this->received_date = null;
            $this->showModal = true;
        } catch (Throwable $e) {
            Log::error('Error opening create acquisition modal: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Unable to initialize new acquisition form.', type: 'error');
        }
    }

    public function addMoreFromExisting(int $id): void
    {
        if (! $this->ensureAuthorized()) {
            return;
        }

        try {
            $this->resetValidation();
            $existing = Acquisition::query()->findOrFail($id);

            $this->resetForm();

            $this->vendor_id = (int) $existing->vendor_id;
            $this->transaction_number = $this->normalizeLower((string) $existing->transaction_number) ?? '';
            $this->delivery_type = $this->normalizeLower($existing->delivery_type) ?? 'purchase';
            $this->delivery_date = $existing->delivery_date ? $existing->delivery_date->format('Y-m-d') : now()->format('Y-m-d');

            $this->status = 'pending';
            $this->quantity_ordered = 1;
            $this->quantity_received = 0;
            $this->received_date = null;
            $this->unit_cost = $this->delivery_type === 'donation'
                ? 0.0
                : max(50.0, (float) $existing->unit_cost);

            $this->acquisition_number = $this->generateAcquisitionNumber();
            $this->showModal = true;
        } catch (Throwable $e) {
            Log::error('Error preparing follow-up acquisition: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Unable to load existing acquisition details.', type: 'error');
        }
    }

    public function viewAccessions(int $id): void
    {
        if (! $this->ensureAuthorized()) {
            return;
        }

        try {
            $this->viewingAcquisition = Acquisition::query()
                ->with(['catalog', 'accessions'])
                ->findOrFail($id);
            $this->showAccessionsModal = true;
        } catch (Throwable $e) {
            Log::error('Error loading accessions for acquisition: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Unable to load accessioned items for this acquisition.', type: 'error');
        }
    }

    private function generateAcquisitionNumber(): string
    {
        return DB::transaction(function (): string {
            $year = date('Y');
            $prefix = "acq-{$year}-";

            $latest = Acquisition::query()
                ->whereYear('created_at', $year)
                ->where('acquisition_number', $this->likeOperator(), $prefix . '%')
                ->lockForUpdate()
                ->orderByDesc('id')
                ->first();

            $baseNum = 0;
            if ($latest && preg_match('/-(\d+)$/', (string) $latest->acquisition_number, $matches)) {
                $baseNum = (int) $matches[1];
            }

            $nextNum = str_pad((string) ($baseNum + 1), 3, '0', STR_PAD_LEFT);

            return $prefix . $nextNum;
        });
    }

    public function openEditModal(int $id): void
    {
        if (! $this->ensureAuthorized()) {
            return;
        }

        try {
            $this->resetValidation();
            $this->acquisitionIdBeingEdited = $id;

            $acq = Acquisition::query()->findOrFail($id);

            $this->acquisition_number = $this->normalizeLower((string) $acq->acquisition_number);
            $this->transaction_number = $this->normalizeLower((string) $acq->transaction_number) ?? '';
            $this->status = $this->normalizeLower($acq->status) ?? 'pending';
            $this->delivery_type = $this->normalizeLower($acq->delivery_type) ?? 'purchase';
            $this->vendor_id = (int) $acq->vendor_id;
            $this->catalog_id = (int) $acq->catalog_id;
            $this->quantity_ordered = (int) $acq->quantity_ordered;
            $this->quantity_received = (int) $acq->quantity_received;
            $this->unit_cost = $this->delivery_type === 'donation' ? 0.0 : (float) $acq->unit_cost;
            $this->delivery_date = $acq->delivery_date ? $acq->delivery_date->format('Y-m-d') : null;
            $this->received_date = $acq->received_date ? $acq->received_date->format('Y-m-d') : null;
            $this->remarks = $acq->remarks ? $this->normalizeLower((string) $acq->remarks) : null;

            $this->showModal = true;
        } catch (Throwable $e) {
            Log::error('Error opening edit acquisition modal: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Unable to load acquisition record for editing.', type: 'error');
        }
    }

    private function persistAcquisition(bool $isEditing): array
    {
        $this->cleanFields(['transaction_number', 'remarks']);
        $this->transaction_number = $this->normalizeLower($this->transaction_number) ?? '';
        $this->remarks = $this->normalizeLower($this->remarks);
        $this->delivery_type = $this->normalizeLower($this->delivery_type) ?? 'purchase';
        $this->status = $this->normalizeLower($this->status) ?? 'pending';

        if ($this->delivery_type === 'donation') {
            $this->unit_cost = 0.0;
        }

        $validated = $this->validate(
            $this->validationRules($this->delivery_type),
            $this->validationMessages(),
            $this->validationAttributes()
        );

        $validated['transaction_number'] = $this->normalizeLower($validated['transaction_number']) ?? '';
        $validated['delivery_type'] = $this->normalizeLower($validated['delivery_type']) ?? 'purchase';
        $validated['status'] = $this->normalizeLower($validated['status']) ?? 'pending';
        $validated['remarks'] = $this->normalizeLower($validated['remarks'] ?? null);

        if ($validated['delivery_type'] === 'donation') {
            $validated['unit_cost'] = 0.0;
        } else {
            $validated['unit_cost'] = round((float) $validated['unit_cost'], 2);
        }

        if ((int) $validated['quantity_received'] === 0) {
            $validated['status'] = 'pending';
            $validated['received_date'] = null;
        } elseif ((int) $validated['quantity_received'] < (int) $validated['quantity_ordered']) {
            $validated['status'] = 'partial';
        } else {
            $validated['status'] = 'delivered';
            $validated['received_date'] = $validated['received_date'] ?? now()->format('Y-m-d');
        }

        $maxAttempts = $isEditing ? 1 : 3;
        $saved = false;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                DB::transaction(function () use ($validated, $isEditing): void {
                    if ($isEditing) {
                        $acq = Acquisition::query()
                            ->whereKey($this->acquisitionIdBeingEdited)
                            ->lockForUpdate()
                            ->firstOrFail();

                        $accessionedCount = Accession::query()
                            ->where('acquisition_id', $acq->id)
                            ->lockForUpdate()
                            ->count();

                        if ((int) $validated['quantity_ordered'] < $accessionedCount || (int) $validated['quantity_received'] < $accessionedCount) {
                            throw ValidationException::withMessages([
                                'quantity_received' => "Quantities cannot be lower than {$accessionedCount} because that many items have already been accessioned.",
                            ]);
                        }

                        $updatePayload = [
                            'quantity_ordered'  => (int) $validated['quantity_ordered'],
                            'quantity_received' => (int) $validated['quantity_received'],
                            'status'            => $validated['status'],
                            'delivery_date'     => $validated['delivery_date'],
                            'received_date'     => $validated['received_date'],
                            'remarks'           => $validated['remarks'],
                        ];

                        if ($validated['delivery_type'] === 'donation') {
                            $updatePayload['unit_cost'] = 0.0;
                        }

                        $acq->update($updatePayload);
                    } else {
                        $exists = Acquisition::query()
                            ->where('transaction_number', $validated['transaction_number'])
                            ->where('catalog_id', (int) $this->catalog_id)
                            ->where('vendor_id', (int) $this->vendor_id)
                            ->lockForUpdate()
                            ->exists();

                        if ($exists) {
                            throw ValidationException::withMessages([
                                'catalog_id' => 'This catalog item is already included under this invoice/transaction number for this record.',
                            ]);
                        }

                        $validated['acquisition_number'] = $this->normalizeLower($this->generateAcquisitionNumber());
                        Acquisition::query()->create($validated);
                    }
                });

                $saved = true;
                break;
            } catch (UniqueConstraintViolationException) {
                if ($isEditing || $attempt >= $maxAttempts) {
                    throw ValidationException::withMessages([
                        'transaction_number' => 'A database conflict occurred while saving this record. Please try again.',
                    ]);
                }

                continue;
            }
        }

        if (! $saved) {
            throw ValidationException::withMessages([
                'transaction_number' => 'Unable to save this record after multiple attempts. Please try again.',
            ]);
        }

        return $validated;
    }

    public function saveAcquisition(): void
    {
        if (! $this->ensureAuthorized()) {
            return;
        }

        $isEditing = (bool) $this->acquisitionIdBeingEdited;

        try {
            $this->persistAcquisition($isEditing);

            $message = $isEditing
                ? 'Acquisition record updated successfully.'
                : 'Acquisition record created successfully.';

            $this->showModal = false;
            $this->resetForm();
            $this->dispatch('toast', message: $message, type: 'success');
        } catch (ValidationException $e) {
            $firstError = collect($e->errors())->flatten()->first();
            $this->dispatch('toast', message: $firstError ?? 'Please check the acquisition fields.', type: 'error');
            throw $e;
        } catch (Throwable $e) {
            Log::error('Error saving acquisition: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Unable to save acquisition record right now.', type: 'error');
        }
    }

    public function saveAndCreateAnother(): void
    {
        if (! $this->ensureAuthorized()) {
            return;
        }

        if ($this->acquisitionIdBeingEdited) {
            return;
        }

        try {
            $validated = $this->persistAcquisition(false);

            $savedVendorId = $this->vendor_id;
            $savedTxn = $this->transaction_number;
            $savedDeliveryType = $this->delivery_type;
            $savedStatus = $validated['status'];
            $savedDeliveryDate = $this->delivery_date;
            $savedDate = $validated['received_date'];

            $this->resetForm();

            $this->vendor_id = $savedVendorId;
            $this->transaction_number = $savedTxn;
            $this->delivery_type = $savedDeliveryType;
            $this->status = $savedStatus;
            $this->delivery_date = $savedDeliveryDate;
            $this->received_date = $savedDate;
            $this->unit_cost = $savedDeliveryType === 'donation' ? 0.0 : 50.0;
            $this->acquisition_number = $this->generateAcquisitionNumber();
            $this->showModal = true;

            $this->dispatch('toast', message: 'Item saved successfully. Ready for the next item on this invoice.', type: 'success');
        } catch (ValidationException $e) {
            $firstError = collect($e->errors())->flatten()->first();
            $this->dispatch('toast', message: $firstError ?? 'Please check the acquisition fields.', type: 'error');
            throw $e;
        } catch (Throwable $e) {
            Log::error('Error in saveAndCreateAnother acquisition: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Unable to save acquisition record right now.', type: 'error');
        }
    }

    public function confirmDelete(int $id): void
    {
        if (! $this->ensureAuthorized()) {
            return;
        }

        try {
            $hasAccessions = Accession::query()->where('acquisition_id', $id)->exists();

            if ($hasAccessions) {
                $this->dispatch('toast', message: 'Cannot delete: Acquisition has active accessioned items attached.', type: 'error');

                return;
            }

            $this->acquisitionIdBeingDeleted = $id;
            $this->showDeleteModal = true;
        } catch (Throwable $e) {
            Log::error('Error checking accessions before delete: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Unable to verify acquisition dependencies.', type: 'error');
        }
    }

    public function deleteAcquisition(): void
    {
        if (! $this->ensureAuthorized()) {
            return;
        }

        if (! $this->acquisitionIdBeingDeleted) {
            $this->showDeleteModal = false;

            return;
        }

        try {
            $outcome = DB::transaction(function (): string {
                $acq = Acquisition::query()
                    ->whereKey($this->acquisitionIdBeingDeleted)
                    ->lockForUpdate()
                    ->first();

                if (! $acq) {
                    return 'missing';
                }

                if (Accession::query()->where('acquisition_id', $acq->id)->lockForUpdate()->exists()) {
                    return 'blocked';
                }

                $acq->delete();

                return 'deleted';
            });

            match ($outcome) {
                'missing' => $this->dispatch('toast', message: 'Acquisition record was already removed.', type: 'error'),
                'blocked' => $this->dispatch('toast', message: 'Deletion blocked: Accession records exist for this acquisition.', type: 'error'),
                'deleted' => $this->dispatch('toast', message: 'Acquisition record deleted successfully.', type: 'success'),
                default   => null,
            };
        } catch (QueryException $e) {
            Log::error('QueryException deleting acquisition: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Cannot delete: Acquisition is referenced by other system records.', type: 'error');
        } catch (Throwable $e) {
            Log::error('Error deleting acquisition: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Unable to delete acquisition record right now.', type: 'error');
        }

        $this->showDeleteModal = false;
        $this->acquisitionIdBeingDeleted = null;
    }

    private function resetForm(): void
    {
        $this->reset([
            'acquisition_number',
            'transaction_number',
            'status',
            'delivery_type',
            'vendor_id',
            'catalog_id',
            'quantity_ordered',
            'quantity_received',
            'unit_cost',
            'delivery_date',
            'received_date',
            'remarks',
            'acquisitionIdBeingEdited',
        ]);
        $this->resetValidation();
        $this->quantity_ordered = 1;
        $this->quantity_received = 0;
        $this->unit_cost = 50.0;
        $this->delivery_type = 'purchase';
        $this->status = 'pending';
    }

    private function filteredAcquisitionsQuery(): Builder
    {
        $likeOperator = $this->likeOperator();
        $searchTerm = addcslashes($this->normalizeLower($this->search) ?? '', '%_\\');

        return Acquisition::query()
            ->with(['catalog.author', 'catalog.assetType', 'vendor'])
            ->when($searchTerm !== '', function (Builder $query) use ($likeOperator, $searchTerm): void {
                $query->where(function (Builder $q) use ($likeOperator, $searchTerm): void {
                    $q->where('acquisition_number', $likeOperator, "%{$searchTerm}%")
                        ->orWhere('transaction_number', $likeOperator, "%{$searchTerm}%")
                        ->orWhere('status', $likeOperator, "%{$searchTerm}%")
                        ->orWhere('delivery_type', $likeOperator, "%{$searchTerm}%")
                        ->orWhereHas('catalog', fn (Builder $sub) => $sub->where('title', $likeOperator, "%{$searchTerm}%"))
                        ->orWhereHas('catalog.author', fn (Builder $sub) => $sub->where('name', $likeOperator, "%{$searchTerm}%"))
                        ->orWhereHas('catalog.assetType', fn (Builder $sub) => $sub->where('name', $likeOperator, "%{$searchTerm}%"))
                        ->orWhereHas('vendor', fn (Builder $sub) => $sub->where('company_name', $likeOperator, "%{$searchTerm}%"));
                });
            })
            ->latest();
    }

    public function exportExcel(): BinaryFileResponse|StreamedResponse|null
    {
        if (! $this->ensureAuthorized()) {
            return null;
        }

        try {
            $term = $this->normalizeLower($this->search) ?? '';

            return Excel::download(
                new AcquisitionsExcelExport($term),
                'acquisitions-report-' . now()->format('Y-m-d_His') . '.xlsx'
            );
        } catch (Throwable $e) {
            Log::error('Error exporting acquisitions Excel: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Unable to export acquisitions Excel report.', type: 'error');

            return null;
        }
    }

    public function exportPdf(): ?StreamedResponse
    {
        if (! $this->ensureAuthorized()) {
            return null;
        }

        try {
            $term = $this->normalizeLower($this->search) ?? '';
            $acquisitions = $this->filteredAcquisitionsQuery()->get();

            $pdf = Pdf::loadView('pdf.acquisitions-report', [
                'acquisitions' => $acquisitions,
                'searchTerm'   => $term,
                'date'         => now(),
            ])->setPaper('a4', 'landscape');

            return response()->streamDownload(function () use ($pdf): void {
                echo $pdf->output();
            }, 'acquisitions-report-' . now()->format('Y-m-d') . '.pdf');
        } catch (Throwable $e) {
            Log::error('Error exporting acquisitions PDF: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Unable to export acquisitions PDF report.', type: 'error');

            return null;
        }
    }

    public function render(): View
    {
        try {
            $acquisitions = $this->filteredAcquisitionsQuery()
                ->paginate($this->perPage, ['*'], 'acquisitionsPage');
        } catch (Throwable $e) {
            Log::error('Error rendering acquisitions list: ' . $e->getMessage());
            $acquisitions = new LengthAwarePaginator([], 0, $this->perPage, 1, [
                'pageName' => 'acquisitionsPage',
            ]);
        }

        return view('livewire.acquisitions', [
            'acquisitions' => $acquisitions,
            'vendors'      => $this->vendors,
            'catalogs'     => $this->catalogs,
        ]);
    }
}
