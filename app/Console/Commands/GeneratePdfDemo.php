<?php

namespace App\Console\Commands;

use App\Jobs\RenderDemoPdf;
use App\Models\StoredFile;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Documents\DemoDocument;
use App\Services\Documents\PdfRenderer;
use App\Services\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;

class GeneratePdfDemo extends Command
{
    protected $signature = 'send:pdf-demo {--tenant= : ID da empresa fictícia} {--actor= : ID do usuário autorizado}';

    protected $description = 'Gerar evidências locais ou enfileirar PDFs fictícios para armazenamento privado';

    public function handle(PdfRenderer $renderer, TenantContext $context): int
    {
        abort_unless(app()->environment(['local', 'testing']), 403);
        if ($this->option('tenant') || $this->option('actor')) {
            if (! ctype_digit((string) $this->option('tenant')) || ! ctype_digit((string) $this->option('actor'))) {
                $this->error('Informe ambos os IDs.');

                return self::FAILURE;
            }

            $actor = User::query()->findOrFail($this->option('actor'));
            $context->activate($actor, Tenant::query()->findOrFail($this->option('tenant')));
            try {
                Gate::forUser($actor)->authorize('generateDemoPdf', StoredFile::class);
                foreach ([1, 2] as $variant) {
                    $job = new RenderDemoPdf($context->tenantId(), $actor->id, new DemoDocument($variant), actingRoleId: $context->actingRoleId());
                    dispatch($job)->onConnection('redis')->onQueue('pdf-demo')->afterCommit();
                    $this->info('Solicitação: '.$job->requestId);
                }
            } finally {
                $context->clear();
            }

            return self::SUCCESS;
        }

        File::ensureDirectoryExists(base_path('output/pdf'));
        foreach ([1, 2] as $variant) {
            $start = hrtime(true);
            $bytes = $renderer->render('pdf.demo-v1', new DemoDocument($variant), actingRoleId: $context->actingRoleId());
            $path = base_path('output/pdf/demo-'.$variant.'.pdf');
            file_put_contents($path, $bytes);
            $this->info(sprintf('%s | %d bytes | %.2f s | peak PHP %.2f MiB | SHA-256 %s', basename($path), strlen($bytes), (hrtime(true) - $start) / 1e9, memory_get_peak_usage(true) / 1048576, hash('sha256', $bytes)));
        }

        return self::SUCCESS;
    }
}
