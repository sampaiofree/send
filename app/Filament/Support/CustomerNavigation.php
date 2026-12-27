<?php

namespace App\Filament\Support;

use App\Filament\Resources\CustomerResource;
use App\Models\Customer;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Illuminate\Support\HtmlString;

final class CustomerNavigation
{
    private const ICONS = [
        'dados' => 'heroicon-o-identification',
        'contatos' => 'heroicon-o-users',
        'unidades' => 'heroicon-o-building-office-2',
        'equipamentos' => 'heroicon-o-wrench-screwdriver',
        'portal' => 'heroicon-o-key',
    ];

    /** @param array<string, string> $sections */
    public static function register(Customer $customer, array $sections, string $active): void
    {
        $items = [];
        foreach ($sections as $slug => $label) {
            $items[] = NavigationItem::make($label)
                ->icon(self::ICONS[$slug])
                ->activeWhen(fn (): bool => $active === $slug)
                ->url(CustomerResource::getUrl('view', ['record' => $customer, 'aba' => $slug]));
        }

        $navigation = (new NavigationBuilder)
            ->item(NavigationItem::make('Voltar aos clientes')
                ->icon('heroicon-o-arrow-left')
                ->extraAttributes(['class' => 'customer-back'])
                ->url(CustomerResource::listUrl()))
            ->group(NavigationGroup::make(new HtmlString(view('filament.customers.sidebar', ['customer' => $customer])->render()))
                ->collapsible(false)
                ->extraSidebarAttributes(['class' => 'customer-areas'])
                ->items($items));

        request()->attributes->set(self::class, $navigation);
    }
}
