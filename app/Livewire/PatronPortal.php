<?php

namespace App\Livewire;

use App\Models\Accession;
use App\Models\Acquisition;
use App\Models\AssetType;
use App\Models\Catalog;
use App\Models\Patron;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

#[Layout('components.layouts.kiosk')]
#[Title('Patron Portal & OPAC Catalog')]
class PatronPortal extends Component
{
    use WithPagination;

    public string $activeTab = 'catalog'; // catalog | records | profile
    public string $recordFilter = 'all'; // all | borrowed | overdue | returned
    public string $recordSearch = '';
    public int $recordPerPage = 10;

    public string $search = '';
    public string $assetTypeFilter = 'all';
    public string $assetTypeSearch = '';
    public int $catalogPerPage = 12;

    private ?Patron $cachedPatron = null;
    private bool $patronResolved = false;

    /** @var array<string, bool> */
    private static array $tableExistsCache = [];

    /** @var array<string, bool> */
    private static array $columnExistsCache = [];

    private function hasTableCached(string $table): bool
    {
        if (! array_key_exists($table, self::$tableExistsCache)) {
            self::$tableExistsCache[$table] = Schema::hasTable($table);
        }

        return self::$tableExistsCache[$table];
    }

    private function hasColumnCached(string $table, string $column): bool
    {
        $key = "{$table}.{$column}";
        if (! array_key_exists($key, self::$columnExistsCache)) {
            self::$columnExistsCache[$key] = $this->hasTableCached($table) && Schema::hasColumn($table, $column);
        }

        return self::$columnExistsCache[$key];
    }

    private function normalizeLower(?string $value, int $maxLength = 100): string
    {
        $clean = Str::lower(trim(mb_convert_encoding(strip_tags((string) $value), 'UTF-8', 'UTF-8')));

        if ($maxLength > 0 && mb_strlen($clean) > $maxLength) {
            $clean = mb_substr($clean, 0, $maxLength);
        }

        return $clean;
    }

    private function hasActivePatronSession(): bool
    {
        return $this->resolveCurrentPatron() !== null;
    }

    public function setTab(string $tab): void
    {
        $allowed = ['catalog', 'records', 'profile'];
        $cleanTab = Str::lower(trim($tab));
        if (! in_array($cleanTab, $allowed, true)) {
            $cleanTab = 'catalog';
        }

        if (($cleanTab === 'records' || $cleanTab === 'profile') && ! $this->hasActivePatronSession()) {
            $this->activeTab = 'catalog';
            $this->dispatch('toast', type: 'error', message: 'Please sign in as a patron to view your records and profile.');

            return;
        }

        $this->activeTab = $cleanTab;
        $this->resetPage('patronCatalogPage');
        $this->resetPage('patronRecordsPage');
    }

    public function setRecordFilter(string $filter): void
    {
        if (! $this->hasActivePatronSession()) {
            $this->activeTab = 'catalog';
            $this->dispatch('toast', type: 'error', message: 'Active patron session required to filter borrowing records.');

            return;
        }

        $allowed = ['all', 'borrowed', 'overdue', 'returned'];
        $cleanFilter = Str::lower(trim($filter));
        $this->recordFilter = in_array($cleanFilter, $allowed, true) ? $cleanFilter : 'all';
        $this->resetPage('patronRecordsPage');
    }

    public function updatedRecordSearch(): void
    {
        $this->recordSearch = $this->normalizeLower($this->recordSearch);
        $this->resetPage('patronRecordsPage');
    }

    public function updatedRecordPerPage(mixed $value): void
    {
        $allowed = [10, 25, 50];
        $this->recordPerPage = in_array((int) $value, $allowed, true) ? (int) $value : 10;
        $this->resetPage('patronRecordsPage');
    }

    public function updatedSearch(): void
    {
        $this->search = $this->normalizeLower($this->search);
        $this->resetPage('patronCatalogPage');
    }

    public function updatedCatalogPerPage(mixed $value): void
    {
        $allowed = [12, 24, 48];
        $this->catalogPerPage = in_array((int) $value, $allowed, true) ? (int) $value : 12;
        $this->resetPage('patronCatalogPage');
    }

    public function updatedAssetTypeFilter(): void
    {
        $this->resetPage('patronCatalogPage');
    }

    public function updatedAssetTypeSearch(string $value): void
    {
        try {
            $clean = $this->normalizeLower($value);
            $this->assetTypeSearch = $clean;

            if ($clean === '' || $clean === 'all asset types') {
                $this->assetTypeFilter = 'all';
                $this->resetPage('patronCatalogPage');

                return;
            }

            $term = '%' . addcslashes($clean, '%_\\') . '%';
            $matched = AssetType::query()->where('name', $this->likeOperator(), $term)->first();
            if ($matched) {
                $this->assetTypeFilter = (string) $matched->id;
                $this->resetPage('patronCatalogPage');
            } elseif ($this->assetTypeFilter !== 'all') {
                $currentType = AssetType::query()->find($this->assetTypeFilter);
                if (! $currentType || Str::lower(trim((string) $currentType->name)) !== $clean) {
                    $this->assetTypeFilter = 'all';
                    $this->resetPage('patronCatalogPage');
                }
            }
        } catch (Throwable $e) {
            Log::error('Failed filtering asset type search in PatronPortal: ' . $e->getMessage(), [
                'exception' => $e,
            ]);
            $this->dispatch('toast', type: 'error', message: 'Unable to filter asset types right now.');
        }
    }

    public function selectAssetType(string $value): void
    {
        try {
            if ($value === 'all' || trim($value) === '') {
                $this->assetTypeFilter = 'all';
                $this->assetTypeSearch = '';
                $this->resetPage('patronCatalogPage');

                return;
            }

            $type = AssetType::query()->find($value);
            if ($type) {
                $this->assetTypeFilter = (string) $type->id;
                $this->assetTypeSearch = Str::lower(trim((string) $type->name));
                $this->resetPage('patronCatalogPage');
            }
        } catch (Throwable $e) {
            Log::error('Failed selecting asset type in PatronPortal: ' . $e->getMessage(), [
                'exception' => $e,
            ]);
            $this->dispatch('toast', type: 'error', message: 'Unable to apply asset type selection.');
        }
    }

    public function clearAssetTypeFilter(): void
    {
        $this->assetTypeFilter = 'all';
        $this->assetTypeSearch = '';
        $this->resetPage('patronCatalogPage');
    }

    public function logoutPatron(): void
    {
        try {
            Session::forget([
                'patron_session_id',
                'patron_id',
                'patron_last_activity',
                'patron_borrower_number',
                'patron_portal_logged_out',
            ]);
            Session::put('patron_portal_logged_out', true);

            if (array_key_exists('patron', config('auth.guards', [])) && Auth::guard('patron')->check()) {
                Auth::guard('patron')->logout();
            }

            Session::regenerateToken();

            $this->cachedPatron = null;
            $this->patronResolved = true;
            $this->activeTab = 'catalog';

            session()->flash('toast', ['type' => 'success', 'message' => 'Patron session ended.']);
            $this->redirect(route('patron.login'), navigate: false);
        } catch (Throwable $e) {
            Log::error('Failed ending patron session in PatronPortal::logoutPatron: ' . $e->getMessage(), [
                'exception' => $e,
            ]);
            $this->dispatch('toast', type: 'error', message: 'Unable to end patron session right now.');
        }
    }

    private function likeOperator(): string
    {
        return DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
    }

    private function patronRelations(): array
    {
        $relations = ['patronType'];

        foreach (['gradeLevel', 'section', 'department', 'strand', 'adviser'] as $relation) {
            if (method_exists(Patron::class, $relation)) {
                $relations[] = $relation;
            }
        }

        return $relations;
    }

    private function resolveCurrentPatron(): ?Patron
    {
        if ($this->patronResolved) {
            return $this->cachedPatron;
        }

        $this->patronResolved = true;

        try {
            $relations = $this->patronRelations();

            $sessionPatronId = Session::get('patron_session_id') ?? Session::get('patron_id');
            if ($sessionPatronId) {
                $patron = Patron::with($relations)->find($sessionPatronId);
                if ($patron) {
                    return $this->cachedPatron = $patron;
                }
            }

            if (array_key_exists('patron', config('auth.guards', [])) && Auth::guard('patron')->check()) {
                $guardUser = Auth::guard('patron')->user();
                if ($guardUser instanceof Patron) {
                    return $this->cachedPatron = $guardUser->loadMissing($relations);
                }
                if ($guardUser?->id) {
                    return $this->cachedPatron = Patron::with($relations)->find($guardUser->id);
                }
            }

            // Do not auto-bind a logged-in staff/admin user's email to a patron session
            // after the patron explicitly ended their session.
            if (! Session::get('patron_portal_logged_out', false)) {
                $authUser = Auth::user();
                if ($authUser?->email) {
                    $emailLower = Str::lower(trim((string) $authUser->email));

                    return $this->cachedPatron = Patron::with($relations)
                        ->whereRaw('LOWER(email) = ?', [$emailLower])
                        ->first();
                }
            }
        } catch (Throwable $e) {
            Log::error('Failed resolving patron in PatronPortal: ' . $e->getMessage(), [
                'exception' => $e,
            ]);
        }

        return $this->cachedPatron = null;
    }

    private function resolveDueColumn(): ?string
    {
        if ($this->hasColumnCached('circulations', 'due_at')) {
            return 'cir.due_at';
        }

        if ($this->hasColumnCached('circulations', 'due_date')) {
            return 'cir.due_date';
        }

        return null;
    }

    private function baseAccessionsForCatalog(string $tableAlias = 'acc'): QueryBuilder
    {
        return Accession::from('accessions as ' . $tableAlias)
            ->join('acquisitions as acq', $tableAlias . '.acquisition_id', '=', 'acq.id')
            ->whereColumn('acq.catalog_id', 'catalogs.id')
            ->toBase();
    }

    private function unaccessionedSubquery(): QueryBuilder
    {
        $hasAcqStatus = $this->hasColumnCached('acquisitions', 'status');
        $hasQty = $this->hasColumnCached('acquisitions', 'quantity');

        $query = Acquisition::from('acquisitions as acq_unacc')
            ->whereColumn('acq_unacc.catalog_id', 'catalogs.id')
            ->toBase();

        if ($hasAcqStatus) {
            $query->where(function (QueryBuilder $sub): void {
                $sub->whereRaw('LOWER(acq_unacc.status) IN (?, ?)', ['unaccession', 'unaccessioned'])
                    ->orWhereNotExists(function (QueryBuilder $accExists): void {
                        $accExists->selectRaw('1')
                            ->from('accessions as acc_chk')
                            ->whereColumn('acc_chk.acquisition_id', 'acq_unacc.id');
                    });
            });
        } else {
            $query->whereNotExists(function (QueryBuilder $accExists): void {
                $accExists->selectRaw('1')
                    ->from('accessions as acc_chk')
                    ->whereColumn('acc_chk.acquisition_id', 'acq_unacc.id');
            });
        }

        return $hasQty
            ? $query->selectRaw('COALESCE(SUM(acq_unacc.quantity), COUNT(*))')
            : $query->selectRaw('COUNT(*)');
    }

    private function getOpacCatalogsQuery(): Builder
    {
        $op = $this->likeOperator();
        $cleanSearch = $this->normalizeLower($this->search);
        $castYearExpr = DB::connection()->getDriverName() === 'pgsql'
            ? 'CAST(catalogs.publication_year AS TEXT)'
            : 'CAST(catalogs.publication_year AS CHAR)';

        return Catalog::with(['author', 'assetType', 'publisher'])
            ->select('catalogs.*')
            ->selectSub(
                $this->baseAccessionsForCatalog('acc_total')->selectRaw('count(*)'),
                'total_copies'
            )
            ->selectSub(
                $this->baseAccessionsForCatalog('acc_avail')
                    ->whereRaw('LOWER(acc_avail.status) = ?', ['available'])
                    ->selectRaw('count(*)'),
                'available_copies'
            )
            ->selectSub(
                $this->baseAccessionsForCatalog('acc_stored')
                    ->whereRaw('LOWER(acc_stored.status) = ?', ['stored'])
                    ->selectRaw('count(*)'),
                'stored_copies'
            )
            ->selectSub(
                $this->unaccessionedSubquery(),
                'unaccessioned_copies'
            )
            ->when($this->assetTypeFilter !== 'all', function (Builder $q): void {
                $q->where('catalogs.asset_type_id', $this->assetTypeFilter);
            })
            ->when($cleanSearch !== '', function (Builder $q) use ($op, $cleanSearch, $castYearExpr): void {
                $term = '%' . addcslashes($cleanSearch, '%_\\') . '%';
                $q->where(function (Builder $sub) use ($op, $term, $castYearExpr): void {
                    $sub->where('catalogs.title', $op, $term)
                        ->orWhere('catalogs.isbn_issn', $op, $term)
                        ->orWhere('catalogs.call_number', $op, $term)
                        ->orWhereRaw("{$castYearExpr} {$op} ?", [$term])
                        ->orWhereHas('author', fn (Builder $a) => $a->where('name', $op, $term))
                        ->orWhereHas('publisher', fn (Builder $p) => $p->where('name', $op, $term))
                        ->orWhereHas('acquisitions.accessions', function (Builder $acc) use ($op, $term): void {
                            $acc->where('call_number', $op, $term)
                                ->orWhere('accession_number', $op, $term);
                        });
                });
            })
            ->latest('catalogs.created_at');
    }

    private function buildPatronCirculationsBaseQuery(int $patronId): ?QueryBuilder
    {
        if (! $this->hasColumnCached('circulations', 'patron_id')) {
            return null;
        }

        return DB::table('circulations as cir')
            ->leftJoin('accessions as acc', 'cir.accession_id', '=', 'acc.id')
            ->leftJoin('acquisitions as acq', 'acc.acquisition_id', '=', 'acq.id')
            ->leftJoin('catalogs as cat', 'acq.catalog_id', '=', 'cat.id')
            ->leftJoin('authors as aut', 'cat.author_id', '=', 'aut.id')
            ->where('cir.patron_id', $patronId);
    }

    private function getPatronCirculationStats(int $patronId): array
    {
        $stats = [
            'borrowed' => 0,
            'overdue'  => 0,
            'returned' => 0,
        ];

        try {
            $base = $this->buildPatronCirculationsBaseQuery($patronId);
            if (! $base) {
                return $stats;
            }

            $hasStatus = $this->hasColumnCached('circulations', 'status');
            $hasReturnedAt = $this->hasColumnCached('circulations', 'returned_at');
            $dueCol = $this->resolveDueColumn();
            $now = Carbon::now();

            $returnedExpr = $hasReturnedAt && $hasStatus
                ? "(cir.returned_at IS NOT NULL OR LOWER(COALESCE(cir.status, '')) IN ('returned', 'completed', 'checked_in'))"
                : ($hasReturnedAt
                    ? '(cir.returned_at IS NOT NULL)'
                    : ($hasStatus
                        ? "(LOWER(COALESCE(cir.status, '')) IN ('returned', 'completed', 'checked_in'))"
                        : '0 = 1'));

            $overdueExpr = $dueCol && $hasStatus
                ? "(NOT {$returnedExpr} AND (LOWER(COALESCE(cir.status, '')) = 'overdue' OR {$dueCol} < ?))"
                : ($dueCol
                    ? "(NOT {$returnedExpr} AND {$dueCol} < ?)"
                    : ($hasStatus
                        ? "(NOT {$returnedExpr} AND LOWER(COALESCE(cir.status, '')) = 'overdue')"
                        : '0 = 1'));

            // Repeat $now once for each occurrence of $overdueExpr in the CASE statement.
            $bindings = [];
            if ($dueCol) {
                $bindings = [$now, $now];
            }

            $summary = (clone $base)
                ->selectRaw("
                    COALESCE(SUM(CASE WHEN {$returnedExpr} THEN 1 ELSE 0 END), 0) as returned_count,
                    COALESCE(SUM(CASE WHEN {$overdueExpr} THEN 1 ELSE 0 END), 0) as overdue_count,
                    COALESCE(SUM(CASE WHEN NOT {$returnedExpr} AND NOT {$overdueExpr} THEN 1 ELSE 0 END), 0) as borrowed_count
                ", $bindings)
                ->first();

            if ($summary) {
                $stats['returned'] = (int) ($summary->returned_count ?? 0);
                $stats['overdue'] = (int) ($summary->overdue_count ?? 0);
                $stats['borrowed'] = (int) ($summary->borrowed_count ?? 0);
            }
        } catch (Throwable $e) {
            Log::error('Failed loading patron circulation stats in PatronPortal: ' . $e->getMessage(), [
                'patron_id' => $patronId,
                'exception' => $e,
            ]);
        }

        return $stats;
    }

    private function getPatronRecordsPaginator(int $patronId): LengthAwarePaginator
    {
        try {
            $base = $this->buildPatronCirculationsBaseQuery($patronId);
            if (! $base) {
                return new LengthAwarePaginator([], 0, $this->recordPerPage, 1, [
                    'pageName' => 'patronRecordsPage',
                ]);
            }

            $op = $this->likeOperator();
            $cleanSearch = $this->normalizeLower($this->recordSearch);
            $hasStatus = $this->hasColumnCached('circulations', 'status');
            $hasReturnedAt = $this->hasColumnCached('circulations', 'returned_at');
            $dueCol = $this->resolveDueColumn();
            $hasBorrowedAt = $this->hasColumnCached('circulations', 'borrowed_at');
            $hasAccNum = $this->hasColumnCached('accessions', 'accession_number');
            $hasCallNum = $this->hasColumnCached('accessions', 'call_number');
            $now = Carbon::now();

            $query = $base->select([
                'cir.id',
                $hasStatus ? DB::raw('LOWER(COALESCE(cir.status, \'\')) as cir_status') : DB::raw('\'\' as cir_status'),
                $hasBorrowedAt ? 'cir.borrowed_at' : DB::raw('cir.created_at as borrowed_at'),
                $dueCol ? DB::raw("{$dueCol} as due_at") : DB::raw('NULL as due_at'),
                $hasReturnedAt ? 'cir.returned_at' : DB::raw('NULL as returned_at'),
                $hasAccNum ? 'acc.accession_number' : DB::raw('NULL as accession_number'),
                $hasCallNum ? 'acc.call_number' : DB::raw('cat.call_number as call_number'),
                DB::raw('COALESCE(cat.title, \'untitled item\') as catalog_title'),
                DB::raw('COALESCE(aut.name, \'n/a\') as author_name'),
            ]);

            if ($this->recordFilter === 'returned') {
                $query->where(function (QueryBuilder $q) use ($hasReturnedAt, $hasStatus): void {
                    if ($hasReturnedAt) {
                        $q->whereNotNull('cir.returned_at');
                    }
                    if ($hasStatus) {
                        $method = $hasReturnedAt ? 'orWhereIn' : 'whereIn';
                        $q->{$method}(DB::raw('LOWER(cir.status)'), ['returned', 'completed', 'checked_in']);
                    }
                });
            } elseif ($this->recordFilter === 'overdue') {
                $query->where(function (QueryBuilder $q) use ($hasReturnedAt, $hasStatus, $dueCol, $now): void {
                    if ($hasReturnedAt) {
                        $q->whereNull('cir.returned_at');
                    }
                    if ($hasStatus) {
                        $q->whereNotIn(DB::raw('LOWER(cir.status)'), ['returned', 'completed', 'checked_in']);
                    }
                    $q->where(function (QueryBuilder $dueSub) use ($hasStatus, $dueCol, $now): void {
                        if ($hasStatus) {
                            $dueSub->whereRaw('LOWER(cir.status) = ?', ['overdue']);
                        }
                        if ($dueCol) {
                            $dueMethod = $hasStatus ? 'orWhere' : 'where';
                            $dueSub->{$dueMethod}($dueCol, '<', $now);
                        }
                    });
                });
            } elseif ($this->recordFilter === 'borrowed') {
                $query->where(function (QueryBuilder $q) use ($hasReturnedAt, $hasStatus, $dueCol, $now): void {
                    if ($hasReturnedAt) {
                        $q->whereNull('cir.returned_at');
                    }
                    if ($hasStatus) {
                        $q->whereNotIn(DB::raw('LOWER(cir.status)'), ['returned', 'completed', 'checked_in', 'overdue']);
                    }
                    if ($dueCol) {
                        $q->where(function (QueryBuilder $notOverdue) use ($dueCol, $now): void {
                            $notOverdue->whereNull($dueCol)
                                ->orWhere($dueCol, '>=', $now);
                        });
                    }
                });
            }

            if ($cleanSearch !== '') {
                $term = '%' . addcslashes($cleanSearch, '%_\\') . '%';
                $query->where(function (QueryBuilder $searchSub) use ($op, $term, $hasAccNum, $hasCallNum): void {
                    $searchSub->where('cat.title', $op, $term)
                        ->orWhere('aut.name', $op, $term);
                    if ($hasAccNum) {
                        $searchSub->orWhere('acc.accession_number', $op, $term);
                    }
                    if ($hasCallNum) {
                        $searchSub->orWhere('acc.call_number', $op, $term);
                    }
                    $searchSub->orWhere('cat.call_number', $op, $term);
                });
            }

            $paginator = $query->orderByDesc('cir.id')->paginate($this->recordPerPage, ['*'], 'patronRecordsPage');

            $paginator->getCollection()->transform(function ($item) use ($now) {
                $status = Str::lower(trim((string) ($item->cir_status ?? '')));
                $isReturned = ! empty($item->returned_at) || in_array($status, ['returned', 'completed', 'checked_in'], true);
                $isOverdue = ! $isReturned && ($status === 'overdue' || (! empty($item->due_at) && Carbon::parse($item->due_at)->lt($now)));

                $item->computed_state = $isReturned ? 'returned' : ($isOverdue ? 'overdue' : 'borrowed');
                $item->borrowed_label = ! empty($item->borrowed_at) ? Carbon::parse($item->borrowed_at)->format('M d, Y') : 'N/A';
                $item->due_label = ! empty($item->due_at) ? Carbon::parse($item->due_at)->format('M d, Y') : 'N/A';
                $item->returned_label = ! empty($item->returned_at) ? Carbon::parse($item->returned_at)->format('M d, Y') : '—';

                return $item;
            });

            return $paginator;
        } catch (Throwable $e) {
            Log::error('Failed loading patron records in PatronPortal: ' . $e->getMessage(), [
                'patron_id' => $patronId,
                'filter'    => $this->recordFilter,
                'exception' => $e,
            ]);
            $this->dispatch('toast', type: 'error', message: 'Unable to load your borrowing records right now.');

            return new LengthAwarePaginator([], 0, $this->recordPerPage, 1, [
                'pageName' => 'patronRecordsPage',
            ]);
        }
    }

    private function extractPatronField(mixed $raw): ?string
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        if ($raw instanceof Model) {
            $raw = $raw->toArray();
        } elseif (is_object($raw)) {
            $raw = (array) $raw;
        } elseif (is_string($raw)) {
            $trimmed = trim($raw);
            if ($trimmed === '') {
                return null;
            }
            if (str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[')) {
                $decoded = json_decode($trimmed, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $raw = $decoded;
                } else {
                    return Str::lower($trimmed);
                }
            } else {
                return Str::lower($trimmed);
            }
        }

        if (is_array($raw)) {
            $name = null;
            $code = null;

            foreach ([
                'name', 'NAME',
                'title', 'TITLE',
                'label', 'LABEL',
                'value', 'VALUE',
                'full_name', 'adviser_name', 'adviser', 'teacher_name',
            ] as $key) {
                if (! empty($raw[$key]) && is_scalar($raw[$key])) {
                    $name = Str::lower(trim((string) $raw[$key]));
                    break;
                }
            }

            if (! $name && (! empty($raw['first_name']) || ! empty($raw['last_name']))) {
                $name = Str::lower(trim(implode(' ', array_filter([
                    $raw['first_name'] ?? null,
                    $raw['middle_name'] ?? null,
                    $raw['last_name'] ?? null,
                    $raw['suffix'] ?? null,
                ]))));
            }

            foreach (['code', 'CODE'] as $codeKey) {
                if (! empty($raw[$codeKey]) && is_scalar($raw[$codeKey])) {
                    $code = Str::lower(trim((string) $raw[$codeKey]));
                    break;
                }
            }

            if ($name && $code && strcasecmp($name, $code) !== 0) {
                return "{$name} ({$code})";
            }

            return $name ?: $code;
        }

        return is_scalar($raw) ? Str::lower(trim((string) $raw)) : null;
    }

    private function resolveRelationOrFallback(Patron $patron, string $relation, string $fkColumn, ?string $fallbackTable = null): string
    {
        try {
            if ($patron->relationLoaded($relation)) {
                $relValue = $this->extractPatronField($patron->getRelation($relation));
                if ($relValue) {
                    return $relValue;
                }
            }

            $attrs = $patron->getAttributes();
            $fkId = $attrs[$fkColumn] ?? $patron->{$fkColumn} ?? null;
            if ($fkId && $fallbackTable && $this->hasTableCached($fallbackTable)) {
                $row = DB::table($fallbackTable)->where('id', $fkId)->first();
                $rowValue = $this->extractPatronField($row);
                if ($rowValue) {
                    return $rowValue;
                }
            }

            $directAttr = $this->extractPatronField($attrs[str_replace('_id', '', $fkColumn)] ?? null);
            if ($directAttr) {
                return $directAttr;
            }
        } catch (Throwable $e) {
            Log::error("Failed resolving {$relation} for patron {$patron->id}: " . $e->getMessage(), [
                'exception' => $e,
            ]);
        }

        return 'N/A';
    }

    private function resolveAdviserDisplay(Patron $patron): string
    {
        $directAdviser = $this->resolveRelationOrFallback($patron, 'adviser', 'adviser_id', 'advisers');
        if ($directAdviser !== 'N/A') {
            return $directAdviser;
        }

        try {
            $attrs = $patron->getAttributes();
            $sectionId = $attrs['section_id'] ?? $patron->section_id ?? null;

            if ($sectionId && $this->hasTableCached('sections')) {
                $sectionRow = DB::table('sections')->where('id', $sectionId)->first();
                if ($sectionRow) {
                    $sectionArr = (array) $sectionRow;
                    if (! empty($sectionArr['adviser_id']) && $this->hasTableCached('advisers')) {
                        $adviserRow = DB::table('advisers')->where('id', $sectionArr['adviser_id'])->first();
                        $adviserName = $this->extractPatronField($adviserRow);
                        if ($adviserName) {
                            return $adviserName;
                        }
                    }

                    $inlineAdviser = $this->extractPatronField($sectionArr['adviser'] ?? $sectionArr['adviser_name'] ?? null);
                    if ($inlineAdviser) {
                        return $inlineAdviser;
                    }
                }
            }
        } catch (Throwable $e) {
            Log::error("Failed resolving section adviser fallback for patron {$patron->id}: " . $e->getMessage(), [
                'exception' => $e,
            ]);
        }

        return 'N/A';
    }

    public function render(): View
    {
        $patron = $this->resolveCurrentPatron();
        if (! $patron && in_array($this->activeTab, ['records', 'profile'], true)) {
            $this->activeTab = 'catalog';
        }

        $op = $this->likeOperator();
        $typeTerm = $this->normalizeLower($this->assetTypeSearch);

        try {
            $assetTypeQuery = AssetType::query();
            if ($typeTerm !== '' && $typeTerm !== 'all asset types') {
                $typeLikeTerm = '%' . addcslashes($typeTerm, '%_\\') . '%';
                $assetTypeQuery->where('name', $op, $typeLikeTerm);
            }
            $assetTypeOptions = $assetTypeQuery->orderBy('name')->limit(100)->get();

            $catalogs = $this->activeTab === 'catalog'
                ? $this->getOpacCatalogsQuery()->paginate($this->catalogPerPage, ['*'], 'patronCatalogPage')
                : new LengthAwarePaginator([], 0, $this->catalogPerPage, 1, [
                    'pageName' => 'patronCatalogPage',
                ]);

            $circulationStats = $patron
                ? $this->getPatronCirculationStats((int) $patron->id)
                : ['borrowed' => 0, 'overdue' => 0, 'returned' => 0];

            $patronRecords = ($patron && $this->activeTab === 'records')
                ? $this->getPatronRecordsPaginator((int) $patron->id)
                : new LengthAwarePaginator([], 0, $this->recordPerPage, 1, [
                    'pageName' => 'patronRecordsPage',
                ]);

            $isTeacher = false;
            $isShs = false;
            $departmentDisplay = 'N/A';
            $strandDisplay = 'N/A';
            $gradeLevelDisplay = 'N/A';
            $sectionDisplay = 'N/A';
            $adviserDisplay = 'N/A';

            if ($patron) {
                $patronTypeName = Str::upper(trim((string) ($patron->patronType?->name ?? '')));
                $isTeacher = str_contains($patronTypeName, 'TEACHER') || str_contains($patronTypeName, 'FACULTY');

                $departmentDisplay = $this->resolveRelationOrFallback($patron, 'department', 'department_id', 'departments');
                $deptUpper = Str::upper($departmentDisplay);
                $isShs = str_contains($deptUpper, 'SHS') || str_contains($deptUpper, 'SENIOR HIGH');

                if ($isShs) {
                    $strandDisplay = $this->resolveRelationOrFallback($patron, 'strand', 'strand_id', 'strands');
                }

                if (! $isTeacher) {
                    $gradeLevelDisplay = $this->resolveRelationOrFallback($patron, 'gradeLevel', 'grade_level_id', 'grade_levels');
                    $sectionDisplay = $this->resolveRelationOrFallback($patron, 'section', 'section_id', 'sections');
                    $adviserDisplay = $this->resolveAdviserDisplay($patron);
                }
            }

            return view('livewire.patron-portal', [
                'patron'            => $patron,
                'isTeacher'         => $isTeacher,
                'isShs'             => $isShs,
                'departmentDisplay' => $departmentDisplay,
                'strandDisplay'     => $strandDisplay,
                'gradeLevelDisplay' => $gradeLevelDisplay,
                'sectionDisplay'    => $sectionDisplay,
                'adviserDisplay'    => $adviserDisplay,
                'catalogs'          => $catalogs,
                'assetTypeOptions'  => $assetTypeOptions,
                'circulationStats'  => $circulationStats,
                'patronRecords'     => $patronRecords,
            ]);
        } catch (Throwable $e) {
            Log::error('Failed to render PatronPortal::render', [
                'tab'        => $this->activeTab,
                'search'     => $this->search,
                'asset_type' => $this->assetTypeFilter,
                'error'      => $e->getMessage(),
                'exception'  => $e,
            ]);
            $this->dispatch('toast', type: 'error', message: 'Unable to load portal data right now.');

            return view('livewire.patron-portal', [
                'patron'            => $patron,
                'isTeacher'         => false,
                'isShs'             => false,
                'departmentDisplay' => 'N/A',
                'strandDisplay'     => 'N/A',
                'gradeLevelDisplay' => 'N/A',
                'sectionDisplay'    => 'N/A',
                'adviserDisplay'    => 'N/A',
                'catalogs'          => new LengthAwarePaginator([], 0, $this->catalogPerPage, 1, [
                    'pageName' => 'patronCatalogPage',
                ]),
                'assetTypeOptions'  => collect(),
                'circulationStats'  => ['borrowed' => 0, 'overdue' => 0, 'returned' => 0],
                'patronRecords'     => new LengthAwarePaginator([], 0, $this->recordPerPage, 1, [
                    'pageName' => 'patronRecordsPage',
                ]),
            ]);
        }
    }
}