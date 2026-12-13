<?php // app/Livewire/AssetDetails/PublishersTab.php

namespace App\Livewire\AssetDetails;

use App\Livewire\Helpers\SanitizesInputs;
use App\Models\Publisher;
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

class PublishersTab extends Component
{
    use WithPagination, SanitizesInputs;

    public string $search = '';
    public int $perPage = 10;

    public bool $showModal = false;
    public bool $showDeleteModal = false;
    public ?int $publisherIdBeingEdited = null;
    public ?int $publisherIdBeingDeleted = null;

    public string $name = '';

    protected function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'min:2',
                'max:255',
                Rule::unique('publishers', 'name')->ignore($this->publisherIdBeingEdited),
            ],
        ];
    }

    protected function messages(): array
    {
        return [
            'name.unique' => 'A publisher with this name already exists.',
            'name.min' => 'Publisher name must be at least 2 characters.',
            'name.max' => 'Publisher name must not exceed 255 characters.',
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
        $this->reset(['name', 'publisherIdBeingEdited']);
        $this->showModal = true;
    }

    public function openEditModal(Publisher $publisher): void
    {
        $this->resetValidation();
        $this->publisherIdBeingEdited = $publisher->id;
        $this->name = Str::title((string) $publisher->name);
        $this->showModal = true;
    }

    public function savePublisher(): void
    {
        $this->cleanFields(['name']);
        $this->name = Str::lower(trim($this->name));

        $this->validate();

        try {
            $message = DB::transaction(function () {
                if ($this->publisherIdBeingEdited) {
                    $publisher = Publisher::lockForUpdate()->findOrFail($this->publisherIdBeingEdited);
                    $publisher->update(['name' => $this->name]);

                    return 'Publisher updated successfully.';
                }

                Publisher::create(['name' => $this->name]);

                return 'Publisher created successfully.';
            });

            $this->showModal = false;
            $this->reset(['name', 'publisherIdBeingEdited']);
            $this->dispatch('toast', message: $message, type: 'success');
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages([
                'name' => 'A publisher with this name already exists.',
            ]);
        } catch (Throwable $e) {
            Log::error('Failed saving publisher in PublishersTab::savePublisher: ' . $e->getMessage(), [
                'publisher_id' => $this->publisherIdBeingEdited,
                'exception' => $e,
            ]);
            $this->dispatch('toast', message: 'Unable to save publisher right now.', type: 'error');
        }
    }

    public function confirmDelete(int $id): void
    {
        $this->publisherIdBeingDeleted = $id;
        $this->showDeleteModal = true;
    }

    public function deletePublisher(): void
    {
        if ($this->publisherIdBeingDeleted) {
            try {
                DB::transaction(function () {
                    $publisher = Publisher::lockForUpdate()->find($this->publisherIdBeingDeleted);

                    if (! $publisher) {
                        return;
                    }

                    $publisher->delete();
                    $this->dispatch('toast', message: 'Publisher deleted successfully.', type: 'success');
                });
            } catch (QueryException $e) {
                Log::error('Publisher deletion query error in PublishersTab::deletePublisher: ' . $e->getMessage(), [
                    'publisher_id' => $this->publisherIdBeingDeleted,
                    'exception' => $e,
                ]);
                $this->dispatch('toast', message: 'Cannot delete: This publisher is linked to existing asset records.', type: 'error');
            } catch (Throwable $e) {
                Log::error('Publisher deletion failed in PublishersTab::deletePublisher: ' . $e->getMessage(), [
                    'publisher_id' => $this->publisherIdBeingDeleted,
                    'exception' => $e,
                ]);
                $this->dispatch('toast', message: 'Unable to delete publisher right now.', type: 'error');
            }
        }

        $this->showDeleteModal = false;
        $this->publisherIdBeingDeleted = null;
    }

    public function render()
    {
        $likeOperator = config('database.default') === 'pgsql' ? 'ilike' : 'like';
        $searchTerm = Str::lower(trim($this->search));

        $publishers = Publisher::query()
            ->when($searchTerm !== '', function ($query) use ($likeOperator, $searchTerm) {
                $query->where('name', $likeOperator, "%{$searchTerm}%");
            })
            ->latest()
            ->paginate($this->perPage);

        return view('livewire.asset-details.publishers-tab', [
            'publishers' => $publishers,
        ]);
    }
}