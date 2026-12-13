<?php // app/Livewire/AssetDetails/GeneralReferencesTab.php

namespace App\Livewire\AssetDetails;

use App\Livewire\Helpers\SanitizesInputs;
use App\Models\GeneralReference;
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

class GeneralReferencesTab extends Component
{
    use WithPagination, SanitizesInputs;

    public string $search = '';
    public int $perPage = 10;

    public bool $showModal = false;
    public bool $showDeleteModal = false;
    public ?int $referenceIdBeingEdited = null;
    public ?int $referenceIdBeingDeleted = null;

    public string $name = '';

    protected function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'min:2',
                'max:255',
                Rule::unique('general_references', 'name')->ignore($this->referenceIdBeingEdited),
            ],
        ];
    }

    protected function messages(): array
    {
        return [
            'name.unique' => 'A general reference with this name already exists.',
            'name.min' => 'General reference name must be at least 2 characters.',
            'name.max' => 'General reference name must not exceed 255 characters.',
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
        $this->reset(['name', 'referenceIdBeingEdited']);
        $this->showModal = true;
    }

    public function openEditModal(GeneralReference $reference): void
    {
        $this->resetValidation();
        $this->referenceIdBeingEdited = $reference->id;
        $this->name = Str::title((string) $reference->name);
        $this->showModal = true;
    }

    public function saveReference(): void
    {
        $this->cleanFields(['name']);
        $this->name = Str::lower(trim($this->name));

        $this->validate();

        try {
            $message = DB::transaction(function () {
                if ($this->referenceIdBeingEdited) {
                    $reference = GeneralReference::lockForUpdate()->findOrFail($this->referenceIdBeingEdited);
                    $reference->update(['name' => $this->name]);

                    return 'General reference updated successfully.';
                }

                GeneralReference::create(['name' => $this->name]);

                return 'General reference created successfully.';
            });

            $this->showModal = false;
            $this->reset(['name', 'referenceIdBeingEdited']);
            $this->dispatch('toast', message: $message, type: 'success');
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages([
                'name' => 'A general reference with this name already exists.',
            ]);
        } catch (Throwable $e) {
            Log::error('Failed saving general reference in GeneralReferencesTab::saveReference: ' . $e->getMessage(), [
                'reference_id' => $this->referenceIdBeingEdited,
                'exception' => $e,
            ]);
            $this->dispatch('toast', message: 'Unable to save general reference right now.', type: 'error');
        }
    }

    public function confirmDelete(int $id): void
    {
        $this->referenceIdBeingDeleted = $id;
        $this->showDeleteModal = true;
    }

    public function deleteReference(): void
    {
        if ($this->referenceIdBeingDeleted) {
            try {
                DB::transaction(function () {
                    $reference = GeneralReference::lockForUpdate()->find($this->referenceIdBeingDeleted);

                    if (! $reference) {
                        return;
                    }

                    $reference->delete();
                    $this->dispatch('toast', message: 'General reference deleted successfully.', type: 'success');
                });
            } catch (QueryException $e) {
                Log::error('General reference deletion query error in GeneralReferencesTab::deleteReference: ' . $e->getMessage(), [
                    'reference_id' => $this->referenceIdBeingDeleted,
                    'exception' => $e,
                ]);
                $this->dispatch('toast', message: 'Cannot delete: This reference is currently linked to existing asset records.', type: 'error');
            } catch (Throwable $e) {
                Log::error('General reference deletion failed in GeneralReferencesTab::deleteReference: ' . $e->getMessage(), [
                    'reference_id' => $this->referenceIdBeingDeleted,
                    'exception' => $e,
                ]);
                $this->dispatch('toast', message: 'Unable to delete general reference right now.', type: 'error');
            }
        }

        $this->showDeleteModal = false;
        $this->referenceIdBeingDeleted = null;
    }

    public function render()
    {
        $likeOperator = config('database.default') === 'pgsql' ? 'ilike' : 'like';
        $searchTerm = Str::lower(trim($this->search));

        $references = GeneralReference::query()
            ->when($searchTerm !== '', function ($query) use ($likeOperator, $searchTerm) {
                $query->where('name', $likeOperator, "%{$searchTerm}%");
            })
            ->latest()
            ->paginate($this->perPage);

        return view('livewire.asset-details.general-references-tab', [
            'references' => $references,
        ]);
    }
}