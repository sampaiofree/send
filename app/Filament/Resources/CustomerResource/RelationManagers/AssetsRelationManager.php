<?php

namespace App\Filament\Resources\CustomerResource\RelationManagers;

use App\Filament\Resources\AssetResource;
use App\Models\Asset;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

class AssetsRelationManager extends RelationManager
{
    protected static string $relationship = 'assets';

    protected static ?string $title = 'Equipamentos e instrumentos';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return Gate::allows('view', $ownerRecord) && Gate::allows('viewAny', Asset::class);
    }

    public function table(Table $table): Table
    {
        Gate::authorize('view', $this->getOwnerRecord());
        Gate::authorize('viewAny', Asset::class);

        return AssetResource::table($table)->heading('Equipamentos do cliente');
    }
}
