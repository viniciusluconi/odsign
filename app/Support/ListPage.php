<?php

namespace App\Support;

use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Uma página das listas das telas. A pedida que não existe mais, porque o último item dela saiu, abre a última que existe, e
 * não uma lista vazia, que parece uma conta sem nada.
 */
final class ListPage
{
    public static function of(Builder $q, int $perPage = 25, string $name = 'page'): LengthAwarePaginator
    {
        $page = $q->paginate($perPage, ['*'], $name);

        return $page->isEmpty() && $page->currentPage() > 1 ? $q->paginate($perPage, ['*'], $name, $page->lastPage()) : $page;
    }

    /** O rodapé da lista (UiPagination). @return array{current_page: int, last_page: int, total: int, per_page: int} */
    public static function meta(LengthAwarePaginator $page): array
    {
        return ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => $page->perPage()];
    }
}
