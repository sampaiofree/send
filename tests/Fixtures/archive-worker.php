<?php

use App\Actions\Certificates\ImportExistingCertificate;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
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
    throw new RuntimeException('Archive concurrency worker requires the dedicated MySQL test database.');
}

[$script, $tenantSlug, $actorId, $customerId, $reservationId, $number] = $argv;
if (! str_starts_with($tenantSlug, 'test-archive-')) {
    throw new RuntimeException('Archive worker requires a fictitious test tenant.');
}
$actor = User::query()->findOrFail($actorId);
app(TenantContext::class)->activate($actor, $tenantSlug);

echo 'READY:'.$server->connection_id.PHP_EOL;
flush();
config(['filesystems.private_disk' => 'private', 'filesystems.disks.private.root' => storage_path('framework/testing/disks/'.$tenantSlug)]);
$pdf = new FPDF;
$pdf->AddPage();
$pdf->SetFont('Arial', '', 12);
$pdf->Cell(40, 10, 'Teste concorrente '.$number);
try {
    app(ImportExistingCertificate::class)->execute($actor, [
        ...($reservationId ? ['qr_reservation_id' => $reservationId] : []),
        'customer_id' => $customerId, 'number' => 'ARQ-'.$number.'/2025', 'revision' => '02', 'issue_date' => '2025-02-04',
        'classification' => 'accredited', 'pdf' => UploadedFile::fake()->createWithContent('teste.pdf', $pdf->Output('S')),
    ]);
    echo 'RESULT:imported'.PHP_EOL;
} catch (ValidationException $e) {
    if (isset($e->errors()['qr_reservation_id'])) {
        echo 'RESULT:used'.PHP_EOL;
    } elseif (isset($e->errors()['revision'])) {
        echo 'RESULT:duplicate'.PHP_EOL;
    } else {
        throw $e;
    }
}
