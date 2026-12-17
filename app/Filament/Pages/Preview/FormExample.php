<?php

namespace App\Filament\Pages\Preview;

use App\Enums\PermissionKey;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class FormExample extends PreviewPage
{
    use HasUnsavedDataChangesAlert;

    protected static ?string $slug = 'preview/formulario';

    protected static ?string $title = 'Formulário completo';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.preview.form-example';

    public ?array $data = [];

    protected static function permission(): PermissionKey
    {
        return PermissionKey::UsersManage;
    }

    public function mount(): void
    {
        $this->authorizePreview();
        $this->form->fill(['title' => 'Revisão dos componentes', 'status' => 'draft', 'person' => 'Marina Costa', 'available' => true]);
        $this->rememberData();
    }

    public function getSubheading(): ?string
    {
        return 'Modelo de edição com seções, validação e ações em página dedicada.';
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Identificação')
                    ->description('Dados principais da amostra.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('title')->label('Título')->required()->maxLength(120),
                        TextInput::make('person')->label('Responsável')->required()->maxLength(120),
                        Select::make('status')->label('Situação')->options(PreviewStatus::class)->required()->native(false),
                        DatePicker::make('review_on')->label('Data de revisão')->displayFormat('d/m/Y'),
                    ]),
                Section::make('Detalhes')
                    ->schema([
                        Textarea::make('summary')->label('Descrição')->required()->maxLength(500)->rows(3),
                        Textarea::make('notes')->label('Observações')->rows(3)->maxLength(1000),
                        Toggle::make('available')->label('Amostra disponível'),
                    ]),
            ]);
    }

    public function save(): void
    {
        $this->authorizePreview();
        $this->form->getState();
        $this->rememberData();
        Notification::make()->success()->title('Formulário validado')->body('Os dados fictícios não foram gravados.')->send();
    }
}
