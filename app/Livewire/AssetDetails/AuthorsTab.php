<?php // app/Livewire/AssetDetails/AuthorsTab.php

namespace App\Livewire\AssetDetails;

use App\Livewire\Helpers\SanitizesInputs;
use App\Models\Author;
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

class AuthorsTab extends Component
{
    use WithPagination, SanitizesInputs;

    public string $search = '';
    public int $perPage = 10;

    // Modal state & form inputs
    public bool $showModal = false;
    public bool $showDeleteModal = false;
    public ?int $authorIdBeingEdited = null;
    public ?int $authorIdBeingDeleted = null;

    public string $name = '';

    protected function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'min:2',
                'max:255',
                Rule::unique('authors', 'name')->ignore($this->authorIdBeingEdited),
            ],
        ];
    }

    protected function messages(): array
    {
        return [
            'name.unique' => 'An author with this name already exists.',
            'name.min' => 'Author name must be at least 2 characters.',
            'name.max' => 'Author name must not exceed 255 characters.',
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
        $this->reset(['name', 'authorIdBeingEdited']);
        $this->showModal = true;
    }

    public function openEditModal(Author $author): void
    {
        $this->resetValidation();
        $this->authorIdBeingEdited = $author->id;
        $this->name = Str::title((string) $author->name);
        $this->showModal = true;
    }

    public function saveAuthor(): void
    {
        $this->cleanFields(['name']);
        $this->name = Str::lower(trim($this->name));

        $this->validate();

        try {
            $message = DB::transaction(function () {
                if ($this->authorIdBeingEdited) {
                    $author = Author::lockForUpdate()->findOrFail($this->authorIdBeingEdited);
                    $author->update(['name' => $this->name]);

                    return 'Author updated successfully.';
                }

                Author::create(['name' => $this->name]);

                return 'Author created successfully.';
            });

            $this->showModal = false;
            $this->reset(['name', 'authorIdBeingEdited']);
            $this->dispatch('toast', message: $message, type: 'success');
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages([
                'name' => 'An author with this name already exists.',
            ]);
        } catch (Throwable $e) {
            Log::error('Failed saving author in AuthorsTab::saveAuthor: ' . $e->getMessage(), [
                'author_id' => $this->authorIdBeingEdited,
                'exception' => $e,
            ]);
            $this->dispatch('toast', message: 'Unable to save author right now.', type: 'error');
        }
    }

    public function confirmDelete(int $id): void
    {
        $this->authorIdBeingDeleted = $id;
        $this->showDeleteModal = true;
    }

    public function deleteAuthor(): void
    {
        if ($this->authorIdBeingDeleted) {
            try {
                DB::transaction(function () {
                    $author = Author::lockForUpdate()->find($this->authorIdBeingDeleted);

                    if (! $author) {
                        return;
                    }

                    $author->delete();
                    $this->dispatch('toast', message: 'Author deleted successfully.', type: 'success');
                });
            } catch (QueryException $e) {
                Log::error('Author deletion query error in AuthorsTab::deleteAuthor: ' . $e->getMessage(), [
                    'author_id' => $this->authorIdBeingDeleted,
                    'exception' => $e,
                ]);
                $this->dispatch('toast', message: 'Cannot delete: This author is linked to existing asset records.', type: 'error');
            } catch (Throwable $e) {
                Log::error('Author deletion failed in AuthorsTab::deleteAuthor: ' . $e->getMessage(), [
                    'author_id' => $this->authorIdBeingDeleted,
                    'exception' => $e,
                ]);
                $this->dispatch('toast', message: 'Unable to delete author right now.', type: 'error');
            }
        }

        $this->showDeleteModal = false;
        $this->authorIdBeingDeleted = null;
    }

    public function render()
    {
        $likeOperator = config('database.default') === 'pgsql' ? 'ilike' : 'like';
        $searchTerm = Str::lower(trim($this->search));

        $authors = Author::query()
            ->when($searchTerm !== '', function ($query) use ($likeOperator, $searchTerm) {
                $query->where('name', $likeOperator, "%{$searchTerm}%");
            })
            ->latest()
            ->paginate($this->perPage);

        return view('livewire.asset-details.authors-tab', [
            'authors' => $authors,
        ]);
    }
}