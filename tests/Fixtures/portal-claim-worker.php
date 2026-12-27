<?php

use App\Actions\Portal\ClaimCustomerPortalInvite;
use App\Models\Tenant;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$server = DB::selectOne('SELECT DATABASE() AS database_name, VERSION() AS version, CURRENT_USER() AS username, CONNECTION_ID() AS connection_id');
if (! app()->environment('testing') || DB::connection()->getDriverName() !== 'mysql' || $server->database_name !== 'send_test' || ! str_starts_with($server->version, '8.4.') || ! str_starts_with($server->username, 'send_test@') || ! preg_match('/^empresa-test-claim-([a-z0-9]{20})$/D', $argv[1], $parts)) {
    throw new RuntimeException('Portal concurrency worker requires isolated MySQL test data.');
}
$tenant = Tenant::where('slug', $argv[1])->sole();
$token = stream_get_contents(STDIN);
echo 'READY:'.$server->connection_id.PHP_EOL;
flush();
try {
    app(ClaimCustomerPortalInvite::class)->execute($tenant, $token, 'race-'.$parts[1].'@example.test', 'Senha-Ficticia-2026!');
    echo 'CLAIMED';
} catch (ValidationException $failure) {
    if (! isset($failure->errors()['invite'])) {
        throw $failure;
    }
    echo 'REJECTED';
}
