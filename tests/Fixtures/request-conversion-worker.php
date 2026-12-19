<?php

use App\Actions\CustomerRequests\ConvertCustomerRequest;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$connection = DB::connection();
$server = DB::selectOne('SELECT DATABASE() AS database_name, VERSION() AS version, CURRENT_USER() AS username, CONNECTION_ID() AS connection_id');
if (! app()->environment('testing') || $connection->getDriverName() !== 'mysql'
    || $server->database_name !== 'send_test' || ! str_starts_with($server->version, '8.4.')
    || ! str_starts_with($server->username, 'send_test@')) {
    throw new RuntimeException('Customer request concurrency worker requires the dedicated MySQL test database.');
}

[$script, $tenantSlug, $actorId, $requestId] = $argv;
if (! str_starts_with($tenantSlug, 'test-requests-')) {
    throw new RuntimeException('Customer request worker requires a fictitious test tenant.');
}
$actor = User::query()->findOrFail($actorId);
app(TenantContext::class)->activate($actor, $tenantSlug);

$converter = app(ConvertCustomerRequest::class);
$data = $converter->prepare($actor, (int) $requestId) + ['model_type' => 'commercial'];
echo 'READY:'.$server->connection_id.PHP_EOL;
flush();
try {
    $converter->execute($actor, (int) $requestId, $data);
    $outcome = 'created';
} catch (ValidationException $failure) {
    if (! isset($failure->errors()['source'])) {
        throw $failure;
    }
    $outcome = 'rejected';
}
echo 'RESULT:'.json_encode(['outcome' => $outcome, 'connection' => $server->connection_id], JSON_THROW_ON_ERROR).PHP_EOL;
