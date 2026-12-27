<?php

namespace App\Filament\Support;

use App\Enums\PermissionKey;
use App\Filament\Pages\ProposalDefaults;
use App\Models\TenantSetting;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\Gate;

final class ProposalCondition
{
    public const LABELS = [
        'technical_scope' => 'Condições técnicas para realização dos serviços',
        'general_conditions' => 'Condições gerais',
    ];

    public const COMMERCIAL_LABELS = [
        'delivery_terms' => 'Prazo de entrega',
        'freight_terms' => 'Transporte/frete',
        'payment_terms' => 'Condições de pagamento',
        'valid_until' => 'Válida até',
        'billing_instructions' => 'Instruções de faturamento',
        'commercial_conditions' => 'Outras condições comerciais',
    ];

    public static function validity(bool $compact = false): DatePicker
    {
        $field = DatePicker::make('valid_until')->label(self::COMMERCIAL_LABELS['valid_until'])->markAsRequired();
        $help = 'Obrigatória para gerar a proposta.';

        return $compact ? $field->hintIcon('heroicon-o-information-circle', $help) : $field->helperText($help);
    }

    /** @return array{Section, ?Section} */
    public static function commercialSections(?TextInput $order, bool $embedded = false): array
    {
        $delivery = Textarea::make('delivery_terms')->label(self::COMMERCIAL_LABELS['delivery_terms'])->markAsRequired()->rows(2)->maxLength(10000);
        $payment = Textarea::make('payment_terms')->label(self::COMMERCIAL_LABELS['payment_terms'])->markAsRequired()->rows(2)->maxLength(10000);
        $freight = Textarea::make('freight_terms')->label(self::COMMERCIAL_LABELS['freight_terms'])->rows(2)->maxLength(10000);
        $additional = [
            Textarea::make('billing_instructions')->label(self::COMMERCIAL_LABELS['billing_instructions'])
                ->hintAction(Action::make('billingInstructionsHelp')
                    ->label('Como preencher as instruções de faturamento')
                    ->icon('heroicon-o-information-circle')->iconButton()->color('gray')
                    ->tooltip('Informe as orientações específicas para emissão da nota fiscal ou os dados da empresa responsável pelo faturamento. Este texto será exibido na proposta enviada ao cliente.')
                    ->livewireClickHandlerEnabled(false))
                ->rows(2)->maxLength(10000)->columnSpan($embedded ? 'full' : 1),
            Textarea::make('commercial_conditions')->label(self::COMMERCIAL_LABELS['commercial_conditions'])
                ->hintAction(Action::make('commercialConditionsHelp')
                    ->label('Como preencher outras condições comerciais')
                    ->icon('heroicon-o-information-circle')->iconButton()->color('gray')
                    ->tooltip('Informe condições comerciais adicionais negociadas com o cliente, como descontos condicionais, cobranças extras ou condições especiais de contratação. Este texto será exibido na proposta enviada ao cliente.')
                    ->livewireClickHandlerEnabled(false))
                ->rows($embedded ? 4 : 2)->maxLength(10000)->columnSpan($embedded ? 'full' : 1),
        ];
        $section = Section::make()->compact()->tap(CaseNavigation::editTarget('case-terms'))->columnSpanFull();
        if ($embedded) {
            $section->contained(false)->columns(['md' => 2])->schema([$delivery, $payment]);
        } else {
            $section->heading('Condições comerciais')->icon('heroicon-o-banknotes');
        }
        if (! $order) {
            return [$section->columns(2)->schema([$delivery, $freight, $payment, self::validity(), ...$additional]), null];
        }

        return [
            $embedded ? $section : $section->columns(['md' => 2, 'lg' => 3])->schema([$delivery, $payment, self::validity()]),
            self::disclosure('case-commercial-extra', 'Condições comerciais adicionais', 'heroicon-o-document-plus',
                ['purchase_order_reference', 'freight_terms', 'billing_instructions', 'commercial_conditions'])
                ->columns(2)->schema([$order, $freight, ...$additional]),
        ];
    }

    public static function disclosure(string $id, string $title, string $icon, array $fields, bool $required = false, ?string $pattern = null): Section
    {
        return Section::make(view('filament.proposals.condition-heading', compact('title', 'fields', 'required', 'pattern')))
            ->key($id, isInheritable: false)->icon($icon)->compact()->columnSpanFull()
            ->tap(CaseNavigation::editTarget($id))
            ->collapsed(fn ($livewire): bool => ! $required || filled($livewire->proposalBaseline[$fields[0]] ?? null))
            ->extraAttributes(['class' => 'send-optional'], merge: true)
            ->extraAlpineAttributes([
                'x-on:form-validation-error.window' => "\$nextTick(() => \$el.querySelector('[data-validation-error]')?.dispatchEvent(new CustomEvent('expand', { bubbles: true })))",
            ], merge: true);
    }

    /** @return list<Section> */
    public static function textSections(bool $linked): array
    {
        if (! $linked) {
            return [
                Section::make('Escopo e condições')->icon('heroicon-o-clipboard-document-list')->compact()
                    ->tap(CaseNavigation::editTarget('case-scope'))->tap(Progressive::after('customer_id'))->columns(2)->columnSpanFull()
                    ->headerActions([self::settingsLink()])
                    ->schema([self::make('technical_scope'), self::make('general_conditions')]),
            ];
        }

        $defaults = TenantSetting::proposalDefaults();
        $sections = [];
        foreach (self::LABELS as $field => $label) {
            $technical = $field === 'technical_scope';
            $sections[] = self::disclosure(
                $technical ? 'case-scope' : 'case-general', $label,
                $technical ? 'heroicon-o-clipboard-document-list' : 'heroicon-o-document-text',
                [$field], required: true, pattern: $defaults[$field],
            )->schema([self::make($field, true)]);
        }

        return $sections;
    }

    private static function settingsLink(): Action
    {
        return Action::make('proposalDefaults')->label('Padrões da proposta')->icon('heroicon-o-arrow-top-right-on-square')
            ->link()->visible(fn () => ProposalDefaults::canAccess())->url(fn () => ProposalDefaults::getUrl())->openUrlInNewTab();
    }

    private static function make(string $field, bool $linked = false): Textarea
    {
        $label = self::LABELS[$field];

        return Textarea::make($field)->label($label)->hiddenLabel($linked)->rows(4)->maxLength(10000)->columnSpanFull()->markAsRequired()
            ->belowLabel($field === 'technical_scope' ? 'Obrigatórias para gerar a proposta e usadas no planejamento da OS.' : 'Obrigatórias para gerar a proposta.')
            ->belowContent([
                Action::make('restore_'.$field)->label('Restaurar padrão')->icon('heroicon-o-arrow-path')->color('gray')
                    ->mountUsing(function (Action $action) use ($field) {
                        if (self::template($field) === null) {
                            $action->cancel();
                        }
                    })
                    ->requiresConfirmation()->modalHeading("Restaurar o padrão de “{$label}”?")
                    ->modalDescription('O texto padrão da empresa substituirá todo o conteúdo deste campo. Os demais campos serão mantidos.')
                    ->modalSubmitActionLabel('Substituir texto')->modalSubmitAction(fn (Action $action) => $action->color('danger'))
                    ->action(function (Set $set) use ($field) {
                        if (($text = self::template($field)) !== null) {
                            $set($field, $text);
                        }
                    }),
                ...($linked ? [self::settingsLink()] : []),
            ]);
    }

    private static function template(string $field): ?string
    {
        Gate::authorize(PermissionKey::ProposalsManage->value);
        $text = TenantSetting::proposalDefaults()[$field];
        if (filled($text)) {
            return $text;
        }

        Notification::make()->warning()->persistent()->title('Texto padrão não cadastrado')
            ->body('Preencha o campo manualmente ou solicite o cadastro do texto em Configurações → Padrões da proposta.')->send();

        return null;
    }
}
