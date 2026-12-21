<?php

use App\Actions\Platform\ClaimAdministratorInvite;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$server = DB::selectOne('SELECT DATABASE() AS db, CURRENT_USER() AS account, CONNECTION_ID() AS id');
if (! app()->environment('testing') || $server->db !== 'send_test' || ! str_starts_with($server->account, 'send_test@')) {
    throw new RuntimeException('Dedicated test database required.');
}

[$token, $email] = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
echo "READY:{$server->id}\n";
flush();
try {
    app(ClaimAdministratorInvite::class)->execute($token, $email, 'test-only-owner-password');
    echo 'ACCEPTED';
} catch (ValidationException) {
    echo 'DENIED';
}
