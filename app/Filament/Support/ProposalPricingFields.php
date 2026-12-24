<?php

namespace App\Filament\Support;

use App\Enums\ServiceClassification;
use App\Models\Service;
use App\Services\Proposals\ProposalTotals;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Collection;

final readonly class ProposalPricingFields
{
    public function __construct(private Collection $services) {}

    public function metadata(): array
    {
        return [
            Hidden::make('pending_key'),
            Hidden::make('suggested_price')->dehydrated(false),
            Hidden::make('price_source')->dehydrated(false),
            Hidden::make('price_choice'),
        ];
    }

    public function selectService(?Service $service, Set $set): void
    {
        $classification = $service?->default_classification?->value;
        $set('classification_hint', $classification);
        $this->suggest($service?->suggestedPriceFor($classification), $set, false);
    }

    public function classification(): Select
    {
        return Select::make('classification_hint')->label('Classificação prevista')
            ->options(collect(ServiceClassification::cases())->mapWithKeys(fn ($value) => [$value->value => $value->getLabel()])->all())
            ->required()
            ->placeholder('Selecione a classificação')
            ->selectablePlaceholder(fn (Get $get): bool => blank($get('classification_hint')))
            ->validationMessages(['required' => 'Selecione a classificação prevista para salvar o item.'])
            ->live()->columnSpanFull()
            ->visible(fn (Get $get) => filled($get('service_id')))
            ->helperText(function (Get $get): ?string {
                $default = $this->services->get($get('service_id'))?->default_classification;

                return $default && $default->value !== $get('classification_hint')
                    ? 'Padrão do serviço: '.$default->getLabel() : null;
            })
            ->afterStateUpdated(function (Get $get, Set $set, $state) {
                $price = $this->services->get($get('service_id'))?->suggestedPriceFor($state);
                $this->suggest($price, $set, $this->manual($get) && filled($get('unit_price')));
            });
    }

    private function suggest(?string $price, Set $set, bool $negotiated): void
    {
        $set('price_resolution', null);
        $set('suggested_price', $price);
        $set('price_choice', $negotiated ? 'pending' : 'automatic');
        if (! $negotiated) {
            $set('unit_price', $price);
        }
    }

    public function edited(Set $set): void
    {
        $set('price_resolution', null);
        $set('price_choice', 'manual');
    }

    private function manual(Get $get): bool
    {
        return ($get('price_choice') ?: $get('price_source')) !== 'automatic';
    }

    public function hint(Get $get): string
    {
        $suggestion = $get('suggested_price');
        $label = filled($suggestion) ? 'Sugestão '.ProposalTotals::format($suggestion) : 'Sem preço sugerido para esta classificação';

        return $label.' · '.match (true) {
            $get('price_choice') === 'pending' => 'Confirme o valor ou digite outro preço.',
            blank($get('unit_price')) => 'Informe o preço unitário.',
            $this->manual($get) => 'Valor manual',
            default => 'Valor automático',
        };
    }

    public function resolution(): ToggleButtons
    {
        return ToggleButtons::make('price_resolution')->label('Preço da nova classificação')->hiddenLabel()
            ->options(fn (Get $get) => [
                ...($get('price_choice') === 'pending' ? ['keep' => 'Manter valor negociado'] : []),
                ...(filled($get('suggested_price')) ? ['automatic' => 'Usar preço sugerido'] : []),
            ])->inline()->live()->dehydrated(false)->columnSpanFull()
            ->visible(fn (Get $get) => $get('price_choice') === 'pending' || ($this->manual($get) && filled($get('suggested_price'))))
            ->afterStateUpdated(function (Set $set, Get $get, $state) {
                if ($state === 'automatic' && filled($get('suggested_price'))) {
                    $set('unit_price', $get('suggested_price'));
                    $set('price_choice', 'automatic');
                } elseif ($state === 'keep') {
                    $set('price_choice', 'keep');
                }
                $set('price_resolution', null);
            });
    }
}
