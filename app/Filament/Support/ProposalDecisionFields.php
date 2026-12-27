<?php

namespace App\Filament\Support;

use App\Actions\Proposals\RecordProposalDecision;
use App\Models\Proposal;
use App\Models\ProposalRevision;
use App\Services\Tenancy\TenantContext;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Illuminate\Support\HtmlString;

final class ProposalDecisionFields
{
    public static function draftNotice(Proposal $proposal, ProposalRevision $issued): ?string
    {
        if ($issued->displayStatus() !== 'awaiting_approval' || ! $proposal->draftBlocksApproval()) {
            return null;
        }
        if (! $proposal->draftRevision) {
            return 'Há alterações comerciais pendentes. A revisão emitida só pode receber uma recusa. Prepare e emita a nova revisão para registrar a aprovação.';
        }

        return 'A revisão '.$proposal->draftRevision->displayNumber().' está em rascunho. A revisão '.$issued->displayNumber()
            .' só pode receber uma recusa. Para gerar a OS, emita a nova revisão e registre a aprovação do cliente.';
    }

    public static function make(bool $refusalOnly, bool $inCase = false, bool $firstApproval = false): array
    {
        $zone = app(TenantContext::class)->tenant()->timezone;
        $choices = $inCase ? [
            'approved' => new HtmlString('<span>Aprovada <small>O cliente aceitou a proposta</small></span>'),
            'rejected' => new HtmlString('<span>Recusada <small>O cliente recusou a proposta</small></span>'),
        ] : ['approved' => 'Aprovada', 'rejected' => 'Recusada'];
        if ($refusalOnly) {
            unset($choices['approved']);
        }
        $decision = ToggleButtons::make('decision')->label('Decisão do cliente')->required()->inline()->columnSpanFull()
            ->options($choices)
            ->icons(['approved' => 'heroicon-o-check-circle', 'rejected' => 'heroicon-o-x-circle'])
            ->extraAttributes(['class' => $inCase ? 'case-decision-choices' : 'send-choice'])
            ->colors(['approved' => 'success', 'rejected' => 'danger']);
        if ($inCase && $firstApproval && ! $refusalOnly) {
            $decision->belowContent(Text::make('A primeira aprovação cria a OS em Aguardando abertura.')
                ->icon('heroicon-o-information-circle')->color('info')->extraAttributes(['role' => 'status'])
                ->visibleJs("\$wire.data.decision === 'approved'"));
        }

        $reference = TextInput::make('reference')->label('Referência da resposta')->maxLength(255);
        $evidence = FileUpload::make('evidence')->label('Comprovante')->storeFiles(false)
            ->acceptedFileTypes(['application/pdf', 'image/png', 'image/jpeg'])->maxSize(10240)
            ->helperText('PDF, PNG ou JPEG de até 10 MB.');
        $notes = Textarea::make('notes')->label('Observações')->rows(2)->maxLength(10000)->columnSpanFull();

        return [
            $decision,
            TextInput::make('authorized_by_name')->label('Nome de quem respondeu pelo cliente')->required()->maxLength(255),
            DateTimePicker::make('decided_at')->label('Data e hora da resposta ('.str_replace('_', ' ', $zone).')')->format('Y-m-d H:i:s')
                ->required()->default(fn () => now($zone)->format('Y-m-d H:i:s')),
            ($inCase ? ToggleButtons::make('method')->inline()->columnSpanFull()
                ->extraAttributes(['class' => 'case-decision-methods'])
                ->icons([
                    'email' => 'heroicon-o-envelope',
                    'purchase_order' => 'heroicon-o-shopping-cart',
                    'written' => 'heroicon-o-pencil-square',
                    'phone' => 'heroicon-o-phone',
                    'other' => 'heroicon-o-ellipsis-horizontal-circle',
                ]) : Select::make('method'))
                ->label('Como o cliente respondeu?')->options(RecordProposalDecision::METHODS)->required(),
            ...($inCase ? [
                Section::make('Evidência da resposta')->icon('heroicon-o-paper-clip')->compact()->columns(2)->columnSpanFull()
                    ->extraAttributes(['class' => 'case-decision-evidence'])
                    ->description('Informe a referência da resposta ou anexe o comprovante.')
                    ->schema([$reference->placeholder('Pedido nº 123 ou e-mail de 15/03'), $evidence]),
                OptionalSection::make('Observações', 'heroicon-o-chat-bubble-left-ellipsis', ['notes'])
                    ->schema([$notes->hiddenLabel()]),
            ] : [
                $reference->helperText('Informe a referência da resposta ou anexe o comprovante.'),
                $evidence->columnSpanFull(),
                $notes,
            ]),
        ];
    }
}
