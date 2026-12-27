<?php

use App\Actions\Executions\ManageExecutionItem;
use App\Actions\Executions\RecordExecutionItem;
use App\Actions\ServiceCases\ItemEquipment;
use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$connection = DB::connection();
$server = DB::selectOne('SELECT DATABASE() AS database_name, VERSION() AS version, CURRENT_USER() AS username, CONNECTION_ID() AS connection_id');
if (! app()->environment('testing') || $connection->getDriverName() !== 'mysql'
    || $server->database_name !== 'send_test' || ! str_starts_with($server->version, '8.4.')
    || ! str_starts_with($server->username, 'send_test@')) {
    throw new RuntimeException('Work order concurrency worker requires the dedicated MySQL test database.');
}

[$script, $tenantSlug, $actorId, $orderId, $fingerprint] = $argv;
if (! str_starts_with($tenantSlug, 'test-work-orders-')) {
    throw new RuntimeException('Work order worker requires a fictitious test tenant.');
}
$actor = User::query()->findOrFail($actorId);
app(TenantContext::class)->activate($actor, $tenantSlug);

echo 'READY:'.$server->connection_id.PHP_EOL;
flush();

$order = WorkOrder::findOrFail($orderId);
if (in_array($fingerprint, ['start', 'claim'], true)) {
    try {
        if ($fingerprint === 'start') {
            $line = $order->releasedRevision->items()->sole();
            app(RecordExecutionItem::class)->create($actor, $order, (string) Str::uuid(), [
                'planned_item_id' => $line->id, 'asset_id' => (int) $argv[5], 'service_id' => $line->service_id, 'quantity' => 1, 'mode' => 'field', 'location_name' => 'Local de teste', 'status' => 'in_progress', 'started_at' => '2025-01-01 10:00:00',
            ]);
        } else {
            app(ManageExecutionItem::class)->run($actor, $order->executionItems()->sole(), $argv[5], 'claim');
        }
        echo 'OK';
    } catch (ValidationException $failure) {
        if (! isset($failure->errors()[$fingerprint === 'start' ? 'asset_id' : 'status'])) {
            throw $failure;
        }
        echo 'CONFLICT';
    }
    exit;
}
if ($fingerprint === 'link-equipment') {
    try {
        app(AuthorizationTransaction::class)->run(function () use ($order, $actor, $argv) {
            Gate::forUser($actor)->authorize('update', $order);
            $line = $order->initialRevision->items()->lockForUpdate()->sole();
            ItemEquipment::add($line, [(int) $argv[5]]);
        });
        echo 'LINKED';
    } catch (ValidationException $failure) {
        if (! isset($failure->errors()['items'])) {
            throw $failure;
        }
        echo 'FULL';
    }
    exit;
}

$number = app(ReleaseWorkOrder::class)->execute($actor, $order, $fingerprint)->number;
echo 'RESULT:'.json_encode([
    'id' => $number->id, 'counter' => $number->counter_value,
    'number' => $number->display_number, 'key' => $fingerprint, 'connection' => $server->connection_id,
], JSON_THROW_ON_ERROR).PHP_EOL;
