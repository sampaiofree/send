<?php

namespace App\Services\Proposals;

use App\Enums\DeliveryStatus;
use App\Models\TenantMembership;
use App\Services\Audit\ActivityRecorder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class DeliveryOutcome
{
    public static function guidance(?string $reason): string
    {
        return match ($reason) {
            'test_mode' => 'O Chait capturou a amostra. Ative o webhook antes de reenviar.',
            'mapping','ignored' => 'Confira o mapeamento e o fluxo no Chait.',
            'conflict' => 'Confira o evento em processamento no Chait antes de reenviar.',
            'duplicate' => 'Evento duplicado. Consulte o registro original no Chait.',
            'rejected' => 'O provedor recusou a solicitação. Revise a configuração e o destino.',
            'destination' => 'Não foi possível validar o servidor. Revise a configuração.',
            'link_revoked' => 'O link foi revogado ou substituído.',
            'channel' => 'A integração mudou ou está indisponível. Teste o canal novamente.',
            'customization' => 'A edição foi desativada. Confira a mensagem novamente.',
            'document' => 'Confira a revisão, o prazo e a integridade do documento.',
            'access' => 'Confira o acesso do operador à empresa e à proposta.',
            'recipient' => 'O cadastro mudou. Selecione o destino novamente.',
            'network','interrupted' => 'Resultado incerto. Confira com o provedor antes de reenviar.',
            null => '',
            default => 'Confira a solicitação e tente novamente.',
        };
    }

    // Also used after middleware failure. No tenant context, payload or credentials required.
    public static function record(int $tenant, int $id, int $actor, DeliveryStatus $status, ?string $reason = null, array $receipt = [], string $expected = 'processing'): void
    {
        DB::transaction(function () use ($tenant, $id, $actor, $status, $reason, $receipt, $expected) {
            $row = DB::table('communication_deliveries as d')->join('communication_batches as b', 'b.id', '=', 'd.batch_id')
                ->where('d.tenant_id', $tenant)->where('b.tenant_id', $tenant)->where('d.id', $id)->where('d.status', $expected)
                ->lockForUpdate()->first(['b.membership_id', 'b.customer_id', 'b.acting_role_id', 'd.channel']);
            if (! $row) {
                return;
            }
            $member = TenantMembership::where('tenant_id', $tenant)->where('user_id', $actor)->findOrFail($row->membership_id);
            DB::table('communication_deliveries')->where('tenant_id', $tenant)->where('id', $id)->where('status', $expected)
                ->update(['status' => $status->value, 'updated_at' => now(), 'reason' => $reason]);
            if ($expected === 'processing') {
                DB::table('communication_attempts')->where('tenant_id', $tenant)->where('delivery_id', $id)->whereNull('finished_at')
                    ->update(['result' => $status->value, 'reason' => $reason, 'finished_at' => now(), 'updated_at' => now(), 'receipt' => $receipt ? Crypt::encryptString(json_encode($receipt, JSON_THROW_ON_ERROR)) : null]);
            }
            $context = ['channel' => $row->channel, 'status' => $status->value, 'reason' => $reason];
            if ($row->acting_role_id !== null) {
                $context += ['mode' => 'profile', 'acting_role_id' => $row->acting_role_id];
            }
            app(ActivityRecorder::class)->internal($member->user, $member->tenant, $member, 'proposal.delivery_result', 'communication_delivery', $id, context: $context, customerId: $row->customer_id);
            if ($reason) {
                Log::warning('proposal.delivery_result', $context + ['tenant_id' => $tenant, 'delivery_id' => $id]);
            }
        });
    }
}
