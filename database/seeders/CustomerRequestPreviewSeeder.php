<?php

namespace Database\Seeders;

use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Enums\PermissionKey;
use App\Models\Customer;
use App\Models\CustomerRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\Service;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class CustomerRequestPreviewSeeder extends Seeder
{
    public function run(TenantContext $context, AuthorizationTransaction $transaction, ManageCustomerRequests $requests, ActivityRecorder $audit): void
    {
        throw_unless(app()->environment('local') && config('ui.preview_enabled') && DB::selectOne('SELECT DATABASE() AS db')->db === 'send_dev', RuntimeException::class);
        $actor = User::where('email', 'homologacao.interno@send.test')->sole();
        $context->activate($actor, 'ui-preview-atlas');
        try {
            $transaction->run(function () use ($context, $actor, $requests, $audit) {
                throw_unless($context->tenant()->legal_name === 'Atlas Metrologia (Demo)', RuntimeException::class);
                $role = Role::where('name', 'Homologação completa (Demo)')->where('active', true)->sole();
                throw_unless($role->membershipAssignments()->sole()->tenant_user_id === $context->membership()->id, RuntimeException::class);
                foreach ([PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage, PermissionKey::CustomerRequestsConvert] as $key) {
                    $permission = Permission::where('key', $key->value)->sole();
                    $grant = RolePermission::firstOrCreate(['role_id' => $role->id, 'permission_id' => $permission->id]);
                    if ($grant->wasRecentlyCreated) {
                        $audit->current($actor, 'role.updated', 'role', $role->id, after: ['permission_id' => $permission->id], context: ['demo' => 'DEV-029A']);
                    }
                }
                $customer = Customer::where('legal_name', 'Brisa Naval (Demo)')->where('active', true)->sole();
                $service = Service::where('name', 'Consultoria técnica (Demo)')->where('active', true)->sole();
                $free = ['quantity' => 1, 'description' => 'O aparelho de medir pressão está com defeito.', 'tag' => 'MAN-029A', 'measurement_range' => '0 a 10 bar', 'execution_location' => 'Oficina'];
                foreach (['Rascunho para complementar', 'Necessidade a identificar', 'Dois itens para orçamento', 'Atendimento encerrado'] as $i => $label) {
                    $notes = 'DEV-029A · '.$label;
                    if (CustomerRequest::where('notes', $notes)->exists()) {
                        continue;
                    }
                    $draft = $requests->save($actor, ['customer_id' => $customer->id, 'notes' => $notes, 'desired_date' => today()->addDays(10)->toDateString(), 'items' => $i === 2 ? [$free, ['service_id' => $service->id, 'quantity' => 2]] : [$free]]);
                    if (in_array($i, [1, 2], true)) {
                        $requests->submit($actor, $draft, 1);
                    }
                    if ($i === 3) {
                        $requests->cancel($actor, $draft, 1, 'Cliente retirou o pedido antes do orçamento.');
                    }
                }
            });
        } finally {
            $context->clear();
        }
    }
}
