<?php

namespace App\Console\Commands;

use App\Enums\DeliveryStatus;
use App\Jobs\DeliverProposal;
use App\Services\Proposals\DeliveryOutcome;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class RecoverProposalDeliveries extends Command
{
    protected $signature = 'send:recover-proposals {tenant}';

    protected $description = 'Recupera solicitações já confirmadas e sinaliza tentativas interrompidas';

    public function handle(): int
    {
        $tenant = DB::table('tenants')->where('slug', $this->argument('tenant'))->value('id');
        if (! $tenant) {
            return self::FAILURE;
        }
        DB::table('communication_deliveries as d')->join('communication_batches as b', 'b.id', '=', 'd.batch_id')
            ->join('tenant_user as m', 'm.id', '=', 'b.membership_id')->where('d.tenant_id', $tenant)->where('b.tenant_id', $tenant)->where('m.tenant_id', $tenant)
            ->whereIn('d.status', ['pending', 'processing'])->where('d.updated_at', '<', now()->subMinutes(2))->select(['d.id', 'd.status', 'm.user_id', 'b.acting_role_id'])
            ->lazyById(100, 'd.id', 'id')->each(function ($row) use ($tenant) {
                if ($row->status === 'processing') {
                    DeliveryOutcome::record($tenant, $row->id, $row->user_id, DeliveryStatus::Unknown, 'interrupted');
                    $this->warn("Entrega #{$row->id} sem confirmação. Confira o provedor.");
                } else {
                    (new DeliverProposal($tenant, $row->user_id, $row->id, $row->acting_role_id))->enqueue();
                }
            });

        return self::SUCCESS;
    }
}
