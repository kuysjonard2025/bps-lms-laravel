<?php // app/Livewire/Catalogs.php

namespace App\Livewire;

use App\Exports\CatalogsExcelExport;
use App\Livewire\Helpers\SanitizesInputs;
use App\Models\AssetType;
use App\Models\Author;
use App\Models\Catalog;
use App\Models\GeneralReference;
use App\Models\Publisher;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

class Catalogs extends Component
{
    use WithPagination, SanitizesInputs;

    public string $search = '';
    public int $perPage = 10;

    public bool $showModal = false;
    public bool $showDeleteModal = false;
    public ?int $catalogIdBeingEdited = null;
    public ?int $catalogIdBeingDeleted = null;

    // Form inputs
    public ?int $author_id = null;
    public ?int $asset_type_id = null;
    public ?int $publisher_id = null;
    public ?int $general_reference_id = null;
    public string $title = '';
    public string $call_number = '';
    public ?string $isbn_issn = null;
    public ?string $edition = null;
    public ?int $publication_year = null;
    public ?string $description = null;

    // Searchable combobox query strings
    public string $authorSearch = '';
    public string $assetTypeSearch = '';
    public string $publisherSearch = '';
    public string $generalReferenceSearch = '';

    #[On('catalogs-imported')]
    public function handleCatalogsImported(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage($value): void
    {
        $allowed = [10, 25, 50];
        $this->perPage = in_array((int) $value, $allowed, true) ? (int) $value : 10;
        $this->resetPage();
    }

    public function exportExcel()
    {
        if (! Auth::check()) {
            abort(403);
        }

        $fileName = 'catalogs-export-' . now()->format('Y-m-d') . '.xlsx';

        return Excel::download(new CatalogsExcelExport($this->search), $fileName);
    }

    public function exportPdf()
    {
        if (! Auth::check()) {
            abort(403);
        }

        $catalogs = Catalog::with(['author', 'assetType', 'publisher', 'generalReference'])
            ->when(trim($this->search) !== '', fn ($query) => $query->search(trim($this->search)))
            ->latest()
            ->get();

        $pdf = Pdf::loadView('pdf.catalogs-report', [
            'catalogs' => $catalogs,
            'search'   => trim($this->search),
        ])->setPaper('a4', 'landscape');

        return response()->streamDownload(
            static fn () => print($pdf->output()),
            'catalogs-report-' . now()->format('Y-m-d') . '.pdf',
        );
    }

    private function likeOperator(): string
    {
        return config('database.default') === 'pgsql' ? 'ilike' : 'like';
    }

    private function buildRules(): array
    {
        return [
            'author_id'            => ['required', 'exists:authors,id'],
            'asset_type_id'        => ['required', 'exists:asset_types,id'],
            'publisher_id'         => ['required', 'exists:publishers,id'],
            'general_reference_id' => ['required', 'exists:general_references,id'],
            'title'                => [
                'required',
                'string',
                'min:3',
                'max:255',
                Rule::unique('catalogs')->where(function ($query) {
                    return $query->where('author_id', $this->author_id)
                        ->where('asset_type_id', $this->asset_type_id)
                        ->where('publisher_id', $this->publisher_id)
                        ->where('general_reference_id', $this->general_reference_id)
                        ->where('publication_year', $this->publication_year);
                })->ignore($this->catalogIdBeingEdited),
            ],
            'call_number'          => ['required', 'string', 'max:50'],
            'isbn_issn'            => [
                'nullable',
                'digits_between:8,20',
                Rule::unique('catalogs', 'isbn_issn')->ignore($this->catalogIdBeingEdited),
            ],
            'edition'              => ['nullable', 'string', 'max:50'],
            'publication_year'     => ['required', 'integer', 'digits:4', 'min:' . (date('Y') - 10), 'max:' . date('Y')],
            'description'          => ['nullable', 'string', 'max:255'],
        ];
    }

    private function validationAttributesMap(): array
    {
        return [
            'title'                => 'Title',
            'call_number'          => 'Call Number',
            'isbn_issn'            => 'ISBN/ISSN',
            'edition'              => 'Edition',
            'publication_year'     => 'Publication Year',
            'description'          => 'Description',
            'author_id'            => 'Author',
            'asset_type_id'        => 'Asset Type',
            'publisher_id'         => 'Publisher',
            'general_reference_id' => 'General Reference',
        ];
    }

    public function updatedAuthorId($value): void
    {
        if (blank($value)) {
            $this->author_id = null;
            $this->authorSearch = '';
        }
    }

    public function updatedAssetTypeId($value): void
    {
        if (blank($value)) {
            $this->asset_type_id = null;
            $this->assetTypeSearch = '';
        }
    }

    public function updatedPublisherId($value): void
    {
        if (blank($value)) {
            $this->publisher_id = null;
            $this->publisherSearch = '';
        }
    }

    public function updatedGeneralReferenceId($value): void
    {
        if (blank($value)) {
            $this->general_reference_id = null;
            $this->generalReferenceSearch = '';
        }
    }

    public function updatedIsbnIssn($value): void
    {
        if (blank($value)) {
            $this->isbn_issn = null;
        }
    }

    public function updatedEdition($value): void
    {
        if (blank($value)) {
            $this->edition = null;
        }
    }

    public function updatedDescription($value): void
    {
        if (blank($value)) {
            $this->description = null;
        }
    }

    public function selectAuthor(int $id): void
    {
        $author = Author::find($id);
        if ($author) {
            $this->author_id = (int) $author->id;
            $this->authorSearch = (string) $author->name;
        }
    }

    public function selectAssetType(int $id): void
    {
        $type = AssetType::find($id);
        if ($type) {
            $this->asset_type_id = (int) $type->id;
            $this->assetTypeSearch = (string) $type->name;
        }
    }

    public function selectPublisher(int $id): void
    {
        $publisher = Publisher::find($id);
        if ($publisher) {
            $this->publisher_id = (int) $publisher->id;
            $this->publisherSearch = (string) $publisher->name;
        }
    }

    public function selectGeneralReference(int $id): void
    {
        $ref = GeneralReference::find($id);
        if ($ref) {
            $this->general_reference_id = (int) $ref->id;
            $this->generalReferenceSearch = (string) $ref->name;
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        $this->resetValidation();
        $this->resetForm();

        $this->publication_year = (int) date('Y');
        $this->showModal = true;
    }

    public function openEditModal(Catalog $catalog): void
    {
        $catalog->loadMissing(['author', 'assetType', 'publisher', 'generalReference']);

        $this->resetValidation();
        $this->catalogIdBeingEdited = $catalog->id;
        $this->author_id            = $catalog->author_id;
        $this->asset_type_id        = $catalog->asset_type_id;
        $this->publisher_id         = $catalog->publisher_id;
        $this->general_reference_id = $catalog->general_reference_id;
        $this->title                = $catalog->title;
        $this->call_number          = $catalog->call_number ?? '';
        $this->isbn_issn            = $catalog->isbn_issn;
        $this->edition              = $catalog->edition;
        $this->publication_year     = (int) $catalog->publication_year;
        $this->description          = $catalog->description;

        $this->authorSearch           = (string) ($catalog->author?->name ?? '');
        $this->assetTypeSearch        = (string) ($catalog->assetType?->name ?? '');
        $this->publisherSearch        = (string) ($catalog->publisher?->name ?? '');
        $this->generalReferenceSearch = (string) ($catalog->generalReference?->name ?? '');

        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetForm();
        $this->resetValidation();
    }

    public function saveCatalog(): void
    {
        if (! Auth::check()) {
            abort(403);
        }

        $this->cleanFields(['title', 'call_number', 'isbn_issn', 'edition', 'description']);

        $this->author_id = blank($this->author_id) ? null : (int) $this->author_id;
        $this->asset_type_id = blank($this->asset_type_id) ? null : (int) $this->asset_type_id;
        $this->publisher_id = blank($this->publisher_id) ? null : (int) $this->publisher_id;
        $this->general_reference_id = blank($this->general_reference_id) ? null : (int) $this->general_reference_id;
        $this->title = Str::lower(trim($this->title));
        $this->call_number = Str::lower(trim($this->call_number));
        $this->isbn_issn = blank($this->isbn_issn) ? null : Str::lower(trim($this->isbn_issn));
        $this->edition = blank($this->edition) ? null : Str::lower(trim($this->edition));
        $this->description = blank($this->description) ? null : Str::lower(trim($this->description));

        $validated = $this->validate($this->buildRules(), [], $this->validationAttributesMap());

        if (blank($validated['isbn_issn'])) {
            $validated['isbn_issn'] = $this->generateUniqueIsbn();
        }

        try {
            $message = DB::transaction(function () use ($validated) {
                if ($this->catalogIdBeingEdited) {
                    $catalog = Catalog::findOrFail($this->catalogIdBeingEdited);
                    $catalog->update($validated);

                    return 'Catalog entry updated successfully.';
                }

                Catalog::create($validated);

                return 'Catalog entry created successfully.';
            });

            $this->closeModal();
            $this->dispatch('toast', message: $message, type: 'success');
        } catch (Throwable $e) {
            Log::error('Failed saving catalog entry in Catalogs::saveCatalog: ' . $e->getMessage(), [
                'catalog_id' => $this->catalogIdBeingEdited,
                'exception'  => $e,
            ]);
            $this->dispatch('toast', message: 'Unable to save catalog entry right now.', type: 'error');
        }
    }

    private function generateUniqueIsbn(): string
    {
        do {
            $generated = '999' . str_pad((string) random_int(0, 9999999999), 10, '0', STR_PAD_LEFT);
        } while (Catalog::where('isbn_issn', $generated)->exists());

        return $generated;
    }

    public function confirmDelete(int $id): void
    {
        if (! Auth::check()) {
            abort(403);
        }

        $catalog = Catalog::find($id);

        if (! $catalog) {
            return;
        }

        if ($catalog->acquisitions()->exists()) {
            $this->dispatch('toast', message: 'Cannot delete catalog item because associated acquisition records exist.', type: 'error');
            return;
        }

        $this->catalogIdBeingDeleted = $id;
        $this->showDeleteModal = true;
    }

    public function deleteCatalog(): void
    {
        if (! Auth::check()) {
            abort(403);
        }

        if ($this->catalogIdBeingDeleted) {
            try {
                DB::transaction(function () {
                    $catalog = Catalog::lockForUpdate()->find($this->catalogIdBeingDeleted);

                    if (! $catalog) {
                        return;
                    }

                    if ($catalog->acquisitions()->exists()) {
                        $this->dispatch('toast', message: 'Deletion blocked: Active acquisition relations exist.', type: 'error');
                        return;
                    }

                    $catalog->delete();
                    $this->dispatch('toast', message: 'Catalog entry deleted successfully.', type: 'success');
                });
            } catch (QueryException $e) {
                Log::error('Catalog deletion query error: ' . $e->getMessage(), ['exception' => $e]);
                $this->dispatch('toast', message: 'Cannot delete catalog entry due to linked system relationships.', type: 'error');
            } catch (Throwable $e) {
                Log::error('Catalog deletion failed: ' . $e->getMessage(), ['exception' => $e]);
                $this->dispatch('toast', message: 'Unable to delete catalog entry right now.', type: 'error');
            }
        }

        $this->showDeleteModal = false;
        $this->catalogIdBeingDeleted = null;
    }

    private function resetForm(): void
    {
        $this->reset([
            'author_id',
            'asset_type_id',
            'publisher_id',
            'general_reference_id',
            'title',
            'call_number',
            'isbn_issn',
            'edition',
            'publication_year',
            'description',
            'catalogIdBeingEdited',
            'authorSearch',
            'assetTypeSearch',
            'publisherSearch',
            'generalReferenceSearch',
        ]);
    }

    #[Layout('components.layouts.app')]
    #[Title('Catalogs')]
    public function render()
    {
        $catalogs = Catalog::with(['author', 'assetType', 'publisher', 'generalReference'])
            ->when(trim($this->search), fn ($query, $term) => $query->search($term))
            ->latest()
            ->paginate($this->perPage);

        $authors = Author::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($item) => ['id' => $item->id, 'name' => Str::title($item->name)])
            ->values();

        $assetTypes = AssetType::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($item) => ['id' => $item->id, 'name' => Str::title($item->name)])
            ->values();

        $publishers = Publisher::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($item) => ['id' => $item->id, 'name' => Str::title($item->name)])
            ->values();

        $generalReferences = GeneralReference::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($item) => ['id' => $item->id, 'name' => Str::title($item->name)])
            ->values();

        return view('livewire.catalogs', [
            'catalogs'          => $catalogs,
            'authors'           => $authors,
            'assetTypes'        => $assetTypes,
            'publishers'        => $publishers,
            'generalReferences' => $generalReferences,
        ]);
    }
}
