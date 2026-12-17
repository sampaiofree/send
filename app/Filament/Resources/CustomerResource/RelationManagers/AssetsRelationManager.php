<?php

namespace App\Filament\Resources\CustomerResource\RelationManagers;

use App\Filament\Resources\AssetResource;
use App\Models\Asset;
use Filament\Actions\Action;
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
        return AssetResource::table($table)
            ->heading('Equipamentos do cliente')
            ->headerActions([
                Action::make('newAsset')->label('Novo equipamento')->icon('heroicon-m-plus')
                    ->authorize(fn () => Gate::allows('create', Asset::class) && Gate::allows('view', $this->getOwnerRecord()) && $this->getOwnerRecord()->active)
                    ->url(fn () => AssetResource::getUrl('create', ['customer' => $this->getOwnerRecord()->id])),
            ]);
    }
}
