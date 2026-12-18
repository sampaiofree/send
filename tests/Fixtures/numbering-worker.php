<?php

use App\Enums\DocumentType;
use App\Enums\TechnicalClassification;
use App\Models\DocumentSequence;
use App\Models\User;
use App\Services\Numbering\DocumentNumberAllocator;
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
    throw new RuntimeException('Numbering concurrency worker requires the dedicated MySQL test database.');
}

[$script, $tenantSlug, $actorId, $sequenceId, $key] = $argv;
if (! str_starts_with($tenantSlug, 'test-numbering-')) {
    throw new RuntimeException('Numbering worker requires a fictitious test tenant.');
}
$actor = User::query()->findOrFail($actorId);
app(TenantContext::class)->activate($actor, $tenantSlug);

echo 'READY:'.$server->connection_id.PHP_EOL;
flush();

$allocator = app(DocumentNumberAllocator::class);
$number = $sequenceId === 'auto'
    ? $allocator->reserveForIssuance($actor, DocumentType::Certificate, $key, TechnicalClassification::Accredited)
    : $allocator->reserve($actor, DocumentSequence::query()->findOrFail($sequenceId), $key);
echo 'RESULT:'.json_encode([
    'id' => $number->id, 'counter' => $number->counter_value,
    'number' => $number->display_number, 'key' => $key, 'connection' => $server->connection_id,
], JSON_THROW_ON_ERROR).PHP_EOL;
