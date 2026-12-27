<?php

namespace App\Filament\Support;

use App\Filament\Pages\Overview;
use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Resources\ProposalResource;
use App\Models\ServiceCase;
use App\Services\Company\CompanyReadiness;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\HtmlString;

/** The same entry point is available on the overview and the commercial lists. */
final class StartServiceCase
{
    public static function make(string $name): Action
    {
        $request = CustomerRequestResource::canCreate();
        $central = ServiceCase::navigation();

        return Action::make($name)->label($central ? 'Novo atendimento' : 'Nova solicitação')
            ->icon('heroicon-m-plus')
            ->visible($request || ($central && ProposalResource::canCreate()))
            ->disabled(fn () => ! app(CompanyReadiness::class)->canStart())
            ->tooltip(fn () => ! app(CompanyReadiness::class)->canStart() ? 'Conclua a configuração inicial na Visão geral.' : null)
            ->url(fn () => app(CompanyReadiness::class)->canStart()
                ? ($request ? CustomerRequestResource::getUrl('create') : ProposalResource::getUrl('create'))
                : null);
    }

    public static function listNotice(): ?HtmlString
    {
        if (app(CompanyReadiness::class)->canStart() || (! CustomerRequestResource::canCreate() && ! ProposalResource::canCreate())) {
            return null;
        }

        return new HtmlString(view('filament.components.company-setup-link')->render());
    }

    public static function notify(bool $preserveForm = false): void
    {
        Notification::make()->warning()->persistent()
            ->title('Configuração inicial pendente')
            ->body('Conclua a configuração da empresa antes de iniciar um atendimento. Se precisar de acesso, procure o administrador da empresa.')
            ->actions($preserveForm ? [
                Action::make('setup')->label('Ver configuração inicial')->link()
                    ->url(Overview::getUrl().'#company-setup')->openUrlInNewTab(),
            ] : [])
            ->send();
    }
}
