<?php

use App\Actions\Certificates\SaveCertificateDraft;
use App\Models\User;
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
    throw new RuntimeException('Certificate draft concurrency worker requires the dedicated MySQL test database.');
}

[$script, $tenantSlug, $actorId, $itemId] = $argv;
if (! str_starts_with($tenantSlug, 'test-drafts-')) {
    throw new RuntimeException('Certificate draft worker requires a fictitious test tenant.');
}
$actor = User::query()->findOrFail($actorId);
app(TenantContext::class)->activate($actor, $tenantSlug);

echo 'READY:'.$server->connection_id.PHP_EOL;
flush();
$certificate = app(SaveCertificateDraft::class)->create($actor, (int) $itemId);
echo 'RESULT:'.$certificate->id.PHP_EOL;
