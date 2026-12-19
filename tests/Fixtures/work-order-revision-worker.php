<?php

use App\Actions\WorkOrders\ManageWorkOrderRevisions;
use App\Actions\WorkOrders\ReleaseWorkOrderRevision;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$server = DB::selectOne('SELECT DATABASE() AS database_name, VERSION() AS version, CURRENT_USER() AS username, CONNECTION_ID() AS connection_id');
[$script, $tenantSlug, $actorId, $orderId, $mode, $key, $revisionId, $fingerprint] = $argv;
if (! app()->environment('testing') || DB::connection()->getDriverName() !== 'mysql' || $server->database_name !== 'send_test' || ! str_starts_with($server->version, '8.4.') || ! str_starts_with($server->username, 'send_test@') || ! str_starts_with($tenantSlug, 'test-work-revisions-')) {
    throw new RuntimeException('Revision worker requires a dedicated fictitious MySQL test context.');
}
$actor = User::query()->findOrFail($actorId);
app(TenantContext::class)->activate($actor, $tenantSlug);
echo 'READY:'.$server->connection_id.PHP_EOL;
flush();
$order = WorkOrder::findOrFail($orderId);
try {
    $manage = app(ManageWorkOrderRevisions::class);
    $revision = match ($mode) {
        'create' => $manage->create($actor, $order, $key, 'Revisão fictícia concorrente'),
        'edit' => $manage->save($actor, $order, (int) $revisionId, $fingerprint, ['scope' => 'Escopo '.$key, 'change_reason' => 'Conferência concorrente'] + $order->revisions()->findOrFail($revisionId)->planningData(), []),
        'release' => app(ReleaseWorkOrderRevision::class)->execute($actor, $order, (int) $revisionId, $fingerprint, ['authorized_by_name' => 'Cliente fictício', 'method' => 'email', 'reference' => 'REV-TEST', 'occurred_at' => '2025-01-02 10:00:00']),
    };
    $result = ['id' => $revision->id, 'status' => $revision->status];
} catch (ValidationException $failure) {
    $result = ['rejected' => true, 'field' => array_key_first($failure->errors())];
}
echo 'RESULT:'.json_encode($result + ['connection' => $server->connection_id], JSON_THROW_ON_ERROR).PHP_EOL;
