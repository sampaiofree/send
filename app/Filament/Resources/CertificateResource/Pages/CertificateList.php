<?php

namespace App\Filament\Resources\CertificateResource\Pages;

use App\Filament\Resources\CertificateResource;
use App\Filament\Support\AuthorizedListRecords;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

abstract class CertificateList extends AuthorizedListRecords
{
    protected static string $resource = CertificateResource::class;

    protected function paginateTableQuery(Builder $query): LengthAwarePaginator
    {
        $records = parent::paginateTableQuery($query);

        // A workflow change can remove the last row from the page we came from.
        if ($records->currentPage() > $records->lastPage()) {
            $this->setPage($records->lastPage(), $this->getTablePaginationPageName());

            return parent::paginateTableQuery($query);
        }

        return $records;
    }
}
