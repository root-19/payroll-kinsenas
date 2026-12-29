<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Search, status filter, sorting and pages for the setup lists. The state
 * lives in the query string.
 */
trait ListsRecords
{
    private const int PER_PAGE = 15;

    protected function company(Request $request): Company
    {
        return $request->user()->company ?? abort(403);
    }

    /**
     * Read a filter from the query string, ignoring arrays and other junk.
     */
    protected function filter(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, 100) : null;
    }

    /**
     * @template TModel of Model
     *
     * @param  HasMany<TModel, Company>  $query
     * @param  list<literal-string>  $columns
     * @return HasMany<TModel, Company>
     */
    protected function search(HasMany $query, ?string $term, array $columns): HasMany
    {
        if ($term === null) {
            return $query;
        }

        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';

        return $query->where(function ($query) use ($columns, $pattern): void {
            foreach ($columns as $column) {
                $query->orWhereRaw($column." like ? escape '!'", [$pattern]);
            }
        });
    }

    /**
     * @template TModel of Model
     *
     * @param  HasMany<TModel, Company>  $query
     * @return HasMany<TModel, Company>
     */
    protected function filterStatus(HasMany $query, ?string $status): HasMany
    {
        return match ($status) {
            'active' => $query->where('is_active', true),
            'inactive' => $query->where('is_active', false),
            default => $query,
        };
    }

    /**
     * Sort by an allowed column and return one page of rows.
     *
     * @template TModel of Model
     *
     * @param  HasMany<TModel, Company>  $query
     * @param  list<string>  $sortable  The first one is the default
     * @param  callable  $row  Turns a model into the array sent to the page
     * @return array{rows: LengthAwarePaginator<int, array<string, mixed>>, sort: string, direction: string}
     */
    protected function page(Request $request, HasMany $query, array $sortable, callable $row): array
    {
        $sort = $this->filter($request, 'sort');
        $sort = in_array($sort, $sortable, true) ? $sort : $sortable[0];
        $direction = $this->filter($request, 'direction') === 'desc' ? 'desc' : 'asc';

        $query->orderBy($sort, $direction)->orderBy('id');

        $rows = $query->paginate(self::PER_PAGE)->withQueryString();

        // The last row of the last page may have been deleted.
        if ($rows->currentPage() > $rows->lastPage()) {
            $rows = $query->paginate(self::PER_PAGE, page: $rows->lastPage())->withQueryString();
        }

        return ['rows' => $rows->through($row), 'sort' => $sort, 'direction' => $direction];
    }
}
