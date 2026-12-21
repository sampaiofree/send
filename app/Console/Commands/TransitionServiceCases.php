<?php

namespace App\Console\Commands;

use App\Actions\ServiceCases\TransitionCases;
use App\Models\Tenant;
use App\Services\Tenancy\TenantContext;
use Illuminate\Console\Command;

class TransitionServiceCases extends Command
{
    protected $signature = 'send:service-cases {tenant} {initial} {--prefix=} {--suffix=} {--year=none} {--annual} {--padding=1} {--apply}';

    protected $description = 'Simula a conciliação de atendimentos de uma empresa de demonstração. Use --apply para ativar.';

    public function handle(TenantContext $context, TransitionCases $transition): int
    {
        $tenant = Tenant::where('slug', $this->argument('tenant'))->firstOrFail();
        $actor = $tenant->memberships()->findOrFail($tenant->owner_membership_id)->user;
        try {
            $context->activate($actor, $tenant);
            $report = $transition->execute($actor, ['initial_counter' => $this->argument('initial'), 'prefix' => $this->option('prefix'), 'suffix' => $this->option('suffix'),
                'year_format' => $this->option('year'), 'padding' => $this->option('padding'), 'reset_annually' => $this->option('annual')], $this->option('apply'));
            $this->line(json_encode($report, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

            return $report['exceptions'] ? self::FAILURE : self::SUCCESS;
        } finally {
            $context->clear();
        }
    }
}
