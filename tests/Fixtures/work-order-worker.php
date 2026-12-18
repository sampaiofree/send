<?php

use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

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
$number = app(ReleaseWorkOrder::class)->execute($actor, $order, $fingerprint, [
    'authorized_by_name' => 'Autorizador Demo', 'occurred_at' => '2025-01-01 09:00:00', 'method' => 'written', 'reference' => 'TESTE-014',
])->number;
echo 'RESULT:'.json_encode([
    'id' => $number->id, 'counter' => $number->counter_value,
    'number' => $number->display_number, 'key' => $fingerprint, 'connection' => $server->connection_id,
], JSON_THROW_ON_ERROR).PHP_EOL;
