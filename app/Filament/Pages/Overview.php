<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Panel;

class Overview extends Page
{
    protected static ?string $slug = 'overview';

    protected static ?string $title = 'Visão geral';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.overview';

    public static function getRoutePath(Panel $panel): string
    {
        return '/';
    }

    public function getSubheading(): ?string
    {
        return 'Área de trabalho da empresa selecionada.';
    }
}
