<?php

namespace App\Filament\Resources\AssetResource\Pages;

use App\Filament\Resources\AssetResource;
use App\Filament\Support\AuthorizedListRecords;

class ListAssets extends AuthorizedListRecords
{
    protected static string $resource = AssetResource::class;
}
