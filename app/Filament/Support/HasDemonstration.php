<?php

namespace App\Filament\Support;

use App\Services\Tenancy\TenantContext;
use Filament\Actions\Action;
use Livewire\Attributes\Locked;

trait HasDemonstration
{
    #[Locked]
    public bool $demonstrating = false;

    protected function demonstrationToggle(): Action
    {
        return Action::make('toggleDemonstration')
            ->label(fn () => $this->demonstrating ? 'Sair da demonstração' : 'Ver demonstração')
            ->icon(fn () => $this->demonstrating ? 'heroicon-o-x-mark' : 'heroicon-o-play')
            ->outlined()->color('gray')
            ->authorize(fn () => $this->canDemonstrate())
            ->action(fn () => $this->toggleDemonstration());
    }

    protected function isDemonstrating(): bool
    {
        return $this->demonstrating && $this->canDemonstrate();
    }

    public function canDemonstrate(): bool
    {
        return app(TenantContext::class)->hasFullAccess();
    }

    public function toggleDemonstration(): void
    {
        abort_unless($this->canDemonstrate(), 403);

        $this->demonstrating = ! $this->demonstrating;
    }
}
