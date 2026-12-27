<?php

namespace App\Filament\Support;

use App\Actions\Proposals\RecordProposalDecision;
use App\Services\Tenancy\TenantContext;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;

final class ProposalDecisionFields
{
    public static function make(bool $expired): array
    {
        $zone = app(TenantContext::class)->tenant()->timezone;

        return [
            ToggleButtons::make('decision')->label('Decisão do cliente')->required()->inline()->columnSpanFull()
                ->options(($expired ? [] : ['approved' => 'Aprovada']) + ['rejected' => 'Recusada'])
                ->icons(['approved' => 'heroicon-o-check-circle', 'rejected' => 'heroicon-o-x-circle'])
                ->extraAttributes(['class' => 'send-choice'])
                ->colors(['approved' => 'success', 'rejected' => 'danger']),
            TextInput::make('authorized_by_name')->label('Nome de quem respondeu pelo cliente')->required()->maxLength(255),
            DateTimePicker::make('decided_at')->label('Data e hora da resposta ('.str_replace('_', ' ', $zone).')')->format('Y-m-d H:i:s')
                ->required()->default(fn () => now($zone)->format('Y-m-d H:i:s')),
            Select::make('method')->label('Como o cliente respondeu?')->options(RecordProposalDecision::METHODS)->required(),
            TextInput::make('reference')->label('Referência da resposta')->maxLength(255)
                ->helperText('Informe a referência da resposta ou anexe o comprovante.'),
            FileUpload::make('evidence')->label('Comprovante')->storeFiles(false)->columnSpanFull()
                ->acceptedFileTypes(['application/pdf', 'image/png', 'image/jpeg'])->maxSize(10240)
                ->helperText('PDF, PNG ou JPEG de até 10 MB.'),
            Textarea::make('notes')->label('Observações')->rows(2)->maxLength(10000)->columnSpanFull(),
        ];
    }
}
