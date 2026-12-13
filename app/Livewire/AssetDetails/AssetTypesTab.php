<?php // app/Livewire/AssetDetails/AssetTypesTab.php

namespace App\Livewire\AssetDetails;

use App\Livewire\Helpers\SanitizesInputs;
use App\Models\AssetType;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

class AssetTypesTab extends Component
{
    use WithPagination, SanitizesInputs;

    public string $search = '';
    public int $perPage = 10;

    public bool $showModal = false;
    public bool $showDeleteModal = false;
    public ?int $assetTypeIdBeingEdited = null;
    public ?int $assetTypeIdBeingDeleted = null;

    public string $name = '';

    protected function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'min:2',
                'max:255',
                Rule::unique('asset_types', 'name')->ignore($this->assetTypeIdBeingEdited),
            ],
        ];
    }

    protected function messages(): array
    {
        return [
            'name.unique' => 'An asset type with this name already exists.',
            'name.min' => 'Asset type name must be at least 2 characters.',
            'name.max' => 'Asset type name must not exceed 255 characters.',
        ];
    }

    public function updatedSearch(): void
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
        $this->resetValidation();
        $this->reset(['name', 'assetTypeIdBeingEdited']);
        $this->showModal = true;
    }

    public function openEditModal(AssetType $assetType): void
    {
        $this->resetValidation();
        $this->assetTypeIdBeingEdited = $assetType->id;
        $this->name = Str::title((string) $assetType->name);
        $this->showModal = true;
    }

    public function saveAssetType(): void
    {
        $this->cleanFields(['name']);
        $this->name = Str::lower(trim($this->name));

        $this->validate();

        try {
            $message = DB::transaction(function () {
                if ($this->assetTypeIdBeingEdited) {
                    $assetType = AssetType::lockForUpdate()->findOrFail($this->assetTypeIdBeingEdited);
                    $assetType->update(['name' => $this->name]);

                    return 'Asset type updated successfully.';
                }

                AssetType::create(['name' => $this->name]);

                return 'Asset type created successfully.';
            });

            $this->showModal = false;
            $this->reset(['name', 'assetTypeIdBeingEdited']);
            $this->dispatch('toast', message: $message, type: 'success');
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages([
                'name' => 'An asset type with this name already exists.',
            ]);
        } catch (Throwable $e) {
            Log::error('Failed saving asset type in AssetTypesTab::saveAssetType: ' . $e->getMessage(), [
                'asset_type_id' => $this->assetTypeIdBeingEdited,
                'exception' => $e,
            ]);
            $this->dispatch('toast', message: 'Unable to save asset type right now.', type: 'error');
        }
    }

    public function confirmDelete(int $id): void
    {
        $this->assetTypeIdBeingDeleted = $id;
        $this->showDeleteModal = true;
    }

    public function deleteAssetType(): void
    {
        if ($this->assetTypeIdBeingDeleted) {
            try {
                DB::transaction(function () {
                    $assetType = AssetType::lockForUpdate()->find($this->assetTypeIdBeingDeleted);

                    if (! $assetType) {
                        return;
                    }

                    $assetType->delete();
                    $this->dispatch('toast', message: 'Asset type deleted successfully.', type: 'success');
                });
            } catch (QueryException $e) {
                Log::error('Asset type deletion query error in AssetTypesTab::deleteAssetType: ' . $e->getMessage(), [
                    'asset_type_id' => $this->assetTypeIdBeingDeleted,
                    'exception' => $e,
                ]);
                $this->dispatch('toast', message: 'Cannot delete: This asset type is currently linked to existing records.', type: 'error');
            } catch (Throwable $e) {
                Log::error('Asset type deletion failed in AssetTypesTab::deleteAssetType: ' . $e->getMessage(), [
                    'asset_type_id' => $this->assetTypeIdBeingDeleted,
                    'exception' => $e,
                ]);
                $this->dispatch('toast', message: 'Unable to delete asset type right now.', type: 'error');
            }
        }

        $this->showDeleteModal = false;
        $this->assetTypeIdBeingDeleted = null;
    }

    public function render()
    {
        $likeOperator = config('database.default') === 'pgsql' ? 'ilike' : 'like';
        $searchTerm = Str::lower(trim($this->search));

        $assetTypes = AssetType::query()
            ->when($searchTerm !== '', function ($query) use ($likeOperator, $searchTerm) {
                $query->where('name', $likeOperator, "%{$searchTerm}%");
            })
            ->latest()
            ->paginate($this->perPage);

        return view('livewire.asset-details.asset-types-tab', [
            'assetTypes' => $assetTypes,
        ]);
    }
}