<?php

use App\Actions\Custody\IssueCustodyReceipt;
use App\Actions\Custody\RecordAssetCustody;
use App\Actions\CustomerRequests\ConvertCustomerRequest;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Actions\Proposals\RecordProposalDecision;
use App\Actions\Proposals\ShareProposal;
use App\Actions\WorkOrders\StartWorkOrderPlanning;
use App\Enums\AssetCustodyEventType;
use App\Models\CustomerRequest;
use App\Models\ServiceCase;
use App\Models\User;
use App\Services\Documents\PdfRenderer;
use App\Services\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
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
    throw new RuntimeException('Customer request concurrency worker requires the dedicated MySQL test database.');
}

[$script, $tenantSlug, $actorId, $requestId, $operation, $value] = $argv;
if (! str_starts_with($tenantSlug, 'test-requests-')) {
    throw new RuntimeException('Customer request worker requires a fictitious test tenant.');
}
$actor = User::query()->findOrFail($actorId);
app(TenantContext::class)->activate($actor, $tenantSlug);

config(['filesystems.disks.private.root' => storage_path('framework/testing/'.$tenantSlug)]);
$request = CustomerRequest::query()->findOrFail($requestId);
if ($operation === 'convert') {
    $converter = app(ConvertCustomerRequest::class);
    $data = array_replace($converter->prepare($actor, $request->id), [
        'model_type' => 'commercial', 'technical_scope' => 'Inspeção', 'general_conditions' => 'Agendar a entrega.', 'payment_terms' => '30 dias', 'delivery_terms' => 'Uma semana',
        'issue_date' => now()->subDay()->toDateString(), 'valid_until' => now()->addWeek()->toDateString(),
    ]);
}
echo 'READY:'.$server->connection_id.PHP_EOL;
flush();
try {
    if (in_array($operation, ['case', 'replay'])) {
        $new = app(ManageCustomerRequests::class)->save($actor, ['customer_id' => $request->customer_id, 'items' => [['description' => 'Pedido fictício', 'quantity' => 1]]], registrationKey: $value ?: (string) Str::uuid());
        $outcome = ServiceCase::whereCustomerRequestId($new->id)->sole()->display_number;
    } elseif ($operation === 'generate') {
        app(ConvertCustomerRequest::class)->saveAndGenerate($actor, [
            'customer_id' => $request->customer_id,
            'items' => [['service_id' => $request->items->sole()->service_id, 'quantity' => 1]],
        ], null, null, $value);
        $outcome = 'created';
    } elseif ($operation === 'copy') {
        config(['services.proposal_origin' => 'https://localhost']);
        $proposal = $request->proposals()->sole();
        $outcome = hash('sha256', app(ShareProposal::class)->copy($actor, $proposal->id, $proposal->current_revision_id));
    } elseif ($operation === 'open') {
        app(StartWorkOrderPlanning::class)->execute($actor, $request->proposals()->sole()->workOrder()->sole());
        $outcome = 'opened';
    } elseif ($operation === 'approve') {
        $proposal = $request->proposals()->sole();
        $decision = app(RecordProposalDecision::class)->execute($actor, $proposal, $proposal->current_revision_id, $proposal->currentRevision->content_hash, [
            'decision' => 'approved', 'decided_at' => $value, 'method' => 'email', 'authorized_by_name' => 'Cliente', 'reference' => 'Teste',
        ]);
        $outcome = $decision->decision;
    } elseif ($operation === 'receipt-document') {
        app()->instance(PdfRenderer::class, new class extends PdfRenderer
        {
            public function renderCustodyReceipt(array $snapshot, CarbonImmutable $issuedAt): string
            {
                $pdf = new FPDF;
                $pdf->AddPage();
                $pdf->SetFont('Arial', '', 12);
                $pdf->Cell(40, 10, 'RECIBO FICTICIO');

                return $pdf->Output('S');
            }
        });
        $case = ServiceCase::whereCustomerRequestId($request->id)->sole();
        $action = app(IssueCustodyReceipt::class);
        $receipt = $action->prepare($actor, $case->id, (string) Str::uuid(), [(int) $value]);
        $action->generate($actor, $case->id, $receipt->id);
        $outcome = 'issued';
    } elseif ($operation === 'receipt') {
        app(RecordAssetCustody::class)->execute($actor, $request, (string) Str::uuid(), AssetCustodyEventType::Received, [
            'asset_ids' => [(int) $value], 'occurred_at' => '2026-01-02 13:00:00',
        ]);
        $outcome = 'created';
    } else {
        $converter->execute($actor, $request->id, $data);
        $outcome = 'created';
    }
} catch (ValidationException $failure) {
    $field = match ($operation) {
        'open' => 'order',
        'receipt' => 'asset_ids',
        'receipt-document' => 'selection',
        'generate' => 'registration_key',
        default => 'source',
    };
    if (! isset($failure->errors()[$field])) {
        throw $failure;
    }
    $outcome = 'rejected';
}
echo 'RESULT:'.json_encode(['outcome' => $outcome, 'connection' => $server->connection_id], JSON_THROW_ON_ERROR).PHP_EOL;
