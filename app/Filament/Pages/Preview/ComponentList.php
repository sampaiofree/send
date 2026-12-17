<?php

namespace App\Filament\Pages\Preview;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

class ComponentList extends PreviewPage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'preview/listagem';

    protected static ?string $title = 'Listagem de exemplo';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-table-cells';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.preview.component-list';

    #[Locked]
    public array $samples = [];

    public function mount(): void
    {
        $this->authorizePreview();

        $titles = [
            'Verificação de contraste', 'Revisão de layout', 'Validação de campos',
            'Navegação por teclado', 'Ajuste de filtros', 'Conferência de espaçamento',
            'Visualização em celular', 'Revisão dos ícones', 'Padronização de botões',
            'Confirmação de ações', 'Mensagens de retorno', 'Teste de paginação',
            'Leitura de estados', 'Comportamento de modal', 'Alinhamento das tabelas',
            'Busca de registros', 'Controle de foco', 'Revisão de tipografia',
            'Campos de seleção', 'Menu recolhível', 'Estado sem resultados',
            'Carregamento parcial', 'Título e subtítulo', 'Formulário extenso',
            'Painel lateral', 'Contexto de navegação', 'Indicador de erro',
            'Validação de datas', 'Feedback de sucesso', 'Composição de seções',
        ];
        $categories = ['Interface', 'Formulários', 'Acessibilidade', 'Navegação'];
        $people = ['Marina Costa', 'Daniel Lima', 'Beatriz Rocha', 'Rafael Alves'];
        $statuses = [PreviewStatus::Complete, PreviewStatus::InProgress, PreviewStatus::Pending, PreviewStatus::Draft, PreviewStatus::Blocked];

        foreach ($titles as $index => $title) {
            $key = sprintf('DEM-%03d', $index + 1);
            $this->samples[$key] = [
                '__key' => $key,
                'title' => $title,
                'category' => $categories[$index % count($categories)],
                'person' => $people[$index % count($people)],
                'status' => $statuses[$index % count($statuses)]->value,
                'updated_on' => now()->subDays((int) floor($index / 2))->toDateString(),
                'notes' => null,
            ];
        }
    }

    public function getSubheading(): ?string
    {
        return 'Amostras fictícias para homologar busca, filtros, paginação e ações.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('newSample')
                ->authorize(fn (): bool => static::canAccess())
                ->label('Nova amostra')
                ->icon('heroicon-m-plus')
                ->slideOver()
                ->modalWidth(Width::ExtraLarge)
                ->modalHeading('Nova amostra')
                ->modalDescription('Preencha os campos para testar o padrão de cadastro rápido.')
                ->modalSubmitActionLabel('Salvar amostra')
                ->modalCancelActionLabel('Cancelar')
                ->closeModalByClickingAway(false)
                ->schema($this->fields())
                ->action(function (array $data): void {
                    $this->authorizePreview();
                    $key = 'DEM-'.Str::upper(Str::random(6));
                    $this->samples = [$key => $this->sampleData($data, $key)] + $this->samples;
                    $this->flushCachedTableRecords();
                    $this->notifySaved();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (?string $search, ?array $filters, ?string $sortColumn, ?string $sortDirection, int|string $page, int|string $recordsPerPage): LengthAwarePaginator => $this->paginatedSamples($search, $filters, $sortColumn, $sortDirection, $page, $recordsPerPage))
            ->columns([
                TextColumn::make('title')
                    ->label('Amostra')
                    ->description(fn (array $record): string => $record['__key'])
                    ->weight('medium')
                    ->searchable()
                    ->sortable()
                    ->wrap(),
                TextColumn::make('category')->label('Categoria')->visibleFrom('md')->sortable(),
                TextColumn::make('person')->label('Responsável')->visibleFrom('lg')->sortable(),
                TextColumn::make('status')
                    ->label('Situação')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => PreviewStatus::from($state)->getLabel())
                    ->color(fn (string $state): string => PreviewStatus::from($state)->getColor())
                    ->sortable(),
                TextColumn::make('updated_on')->label('Atualização')->date('d/m/Y')->visibleFrom('lg')->sortable(),
            ])
            ->searchPlaceholder('Buscar amostra')
            ->searchDebounce('400ms')
            ->filters([
                SelectFilter::make('status')->label('Situação')->options(PreviewStatus::class),
                SelectFilter::make('category')->label('Categoria')->options(self::categories()),
            ])
            ->paginated([10, 25, 50])
            ->enforcePaginationPageOptions()
            ->defaultPaginationPageOption(10)
            ->deferLoading()
            ->loadingSkeleton()
            ->emptyStateHeading(fn (): string => $this->samples === [] ? 'Nenhuma amostra cadastrada' : 'Nenhum resultado encontrado')
            ->emptyStateDescription(fn (): string => $this->samples === [] ? 'Use Nova amostra para adicionar um exemplo.' : 'Tente alterar a busca ou limpar os filtros.')
            ->emptyStateIcon('heroicon-o-document-magnifying-glass')
            ->recordActions([
                Action::make('editSample')
                    ->authorize(fn (): bool => static::canAccess())
                    ->label('Editar')
                    ->icon('heroicon-o-pencil-square')
                    ->iconButton()
                    ->tooltip('Editar amostra')
                    ->slideOver()
                    ->modalWidth(Width::ExtraLarge)
                    ->modalHeading('Editar amostra')
                    ->modalSubmitActionLabel('Salvar alterações')
                    ->modalCancelActionLabel('Cancelar')
                    ->closeModalByClickingAway(false)
                    ->fillForm(fn (array $record): array => $record)
                    ->schema($this->fields())
                    ->action(function (array $record, array $data): void {
                        $this->authorizePreview();
                        $key = $record['__key'];
                        abort_unless(isset($this->samples[$key]), 404);
                        $this->samples[$key] = $this->sampleData($data, $key);
                        $this->flushCachedTableRecords();
                        $this->notifySaved();
                    }),
                Action::make('removeSample')
                    ->authorize(fn (): bool => static::canAccess())
                    ->label('Remover')
                    ->icon('heroicon-o-trash')
                    ->iconButton()
                    ->tooltip('Remover amostra')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Remover amostra?')
                    ->modalDescription('A amostra será removida apenas desta demonstração.')
                    ->modalSubmitActionLabel('Remover')
                    ->modalCancelActionLabel('Cancelar')
                    ->action(function (array $record): void {
                        $this->authorizePreview();
                        unset($this->samples[$record['__key']]);
                        $this->flushCachedTableRecords();
                        Notification::make()->success()->title('Amostra removida')->send();
                    }),
            ]);
    }

    private function fields(): array
    {
        return [
            TextInput::make('title')->label('Título')->required()->maxLength(120)->placeholder('Nome da amostra'),
            Select::make('category')->label('Categoria')->options(self::categories())->required()->native(false),
            TextInput::make('person')->label('Responsável')->required()->maxLength(120),
            Select::make('status')->label('Situação')->options(PreviewStatus::class)->default(PreviewStatus::Draft->value)->required()->native(false),
            Textarea::make('notes')->label('Observações')->rows(3)->maxLength(1000),
        ];
    }

    private static function categories(): array
    {
        return ['Interface' => 'Interface', 'Formulários' => 'Formulários', 'Acessibilidade' => 'Acessibilidade', 'Navegação' => 'Navegação'];
    }

    private function paginatedSamples(?string $search, ?array $filters, ?string $sortColumn, ?string $sortDirection, int|string $page, int|string $recordsPerPage): LengthAwarePaginator
    {
        $this->authorizePreview();

        $records = collect($this->samples);

        if (filled($search)) {
            $needle = Str::lower(trim($search));
            $records = $records->filter(fn (array $sample): bool => Str::contains(Str::lower($sample['title'].' '.$sample['__key']), $needle));
        }

        foreach (['status', 'category'] as $field) {
            if (filled($value = $filters[$field]['value'] ?? null)) {
                $records = $records->where($field, $value instanceof PreviewStatus ? $value->value : $value);
            }
        }

        if (in_array($sortColumn, ['title', 'category', 'person', 'status', 'updated_on'], true)) {
            $records = $records->sortBy($sortColumn, SORT_NATURAL | SORT_FLAG_CASE, $sortDirection === 'desc');
        }

        $perPage = in_array((int) $recordsPerPage, [10, 25, 50], true) ? (int) $recordsPerPage : 10;

        return new LengthAwarePaginator(
            $records->forPage(max(1, (int) $page), $perPage), $records->count(), $perPage, max(1, (int) $page)
        );
    }

    private function sampleData(array $data, string $key): array
    {
        // Filament enum-backed selects may hydrate an enum instance.
        // Keep the fictitious table records in their scalar representation.
        $status = $data['status'];
        $data['status'] = $status instanceof PreviewStatus ? $status->value : PreviewStatus::from($status)->value;

        return $data + ['__key' => $key, 'updated_on' => now()->toDateString()];
    }

    private function notifySaved(): void
    {
        Notification::make()->success()->title('Amostra salva')->body('A alteração vale apenas para esta demonstração.')->send();
    }
}
