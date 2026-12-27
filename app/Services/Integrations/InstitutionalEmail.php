<?php

namespace App\Services\Integrations;

use App\Enums\FilePurpose;
use App\Enums\MessageEvent;
use App\Models\ProposalRevision;
use App\Models\Tenant;
use App\Services\Customers\TaxIdentifier;
use App\Services\Files\LogoThumbnail;
use App\Services\Files\PrivateFileContents;
use App\Services\Proposals\ProposalMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;
use Throwable;

final readonly class InstitutionalEmail
{
    public function __construct(private PrivateFileContents $files) {}

    public function compose(Email $message, Tenant $tenant, string $type, #[\SensitiveParameter] string $body, #[\SensitiveParameter] string $url, ?ProposalRevision $revision = null): Email
    {
        abort_unless(str_starts_with($url, 'https://') && str_contains($body, $url), 422);
        $summary = [];
        $issuer = null;
        if ($type === 'proposal') {
            abort_unless($revision && $revision->tenant_id === $tenant->id, 403);
            $issuer = $revision->snapshot['issuer'];
            abort_unless($issuer['id'] === $tenant->id, 403);
            $summary = $this->summary($revision->snapshot['number'], $revision->displayNumber(), $revision->valid_until->format('d/m/Y'));
        }

        return $message->text($body)->html($this->render($tenant, $type, $body, $url, $summary, false, $message, $issuer));
    }

    /** Use only sample document/recipient data. No access URL is created, even for a mailed sample. */
    public function preview(Tenant $tenant, MessageEvent $event, array $text, ?Email $sample = null): array
    {
        $event->preview($text);
        $values = $event->sample();
        $values['{empresa}'] = preg_replace('/[\r\n]+/', ' ', $tenant->getFilamentName());
        $proposal = $event === MessageEvent::Proposal;
        $url = $proposal ? ProposalMessage::LINK : '[link do portal]';
        if (! $proposal) {
            $values['{link_portal}'] = $url;
        }
        $subject = strtr($text['subject'], $values);
        $body = strtr($text['body'], $values);
        $summary = $proposal ? $this->summary($values['{numero_proposta}'], $values['{revisao}'], $values['{validade}']) : [];
        $html = $this->render($tenant, $proposal ? 'proposal' : 'certificate', $body, $url, $summary, true, $sample);
        $sample?->subject('[Teste] '.$subject)->text("Teste com dados fictícios.\n\n".$body)->html($html);

        return compact('subject', 'body', 'html');
    }

    private function summary(string $number, string $revision, string $validity): array
    {
        return ['Proposta' => $number, 'Revisão' => $revision, 'Válida até' => $validity];
    }

    private function render(Tenant $tenant, string $type, #[\SensitiveParameter] string $body, #[\SensitiveParameter] string $url, array $summary, bool $preview, ?Email $message, ?array $issuer = null): string
    {
        [$title, $action] = match ($type) {
            'proposal' => ['Proposta comercial', 'Visualizar proposta'],
            'certificate' => ['Certificado disponível', 'Acessar meus certificados'],
            'invitation' => ['Convite para o Portal do Cliente', 'Ativar meu acesso'],
            'reset' => ['Redefinição de senha', 'Redefinir minha senha'],
            'access' => ['Acesso ao Portal do Cliente', 'Acessar portal'],
        };
        $data = $issuer ?? $tenant->only('trade_name', 'legal_name', 'tax_id', 'email', 'phone', 'website');
        $company = [
            'name' => ProposalMessage::company($data),
            'legal_name' => $data['legal_name'],
            'tax_id' => TaxIdentifier::format($data['tax_id'] ?? null),
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'website' => $data['website'] ?? null,
        ];
        $logo = $logoWidth = $logoHeight = null;
        if ($png = $this->logo($tenant, $issuer)) {
            [$w, $h] = getimagesizefromstring($png);
            $scale = min(1, 128 / $w, 54 / $h);
            $logoWidth = max(1, (int) round($w * $scale));
            $logoHeight = max(1, (int) round($h * $scale));
            if ($message) {
                $image = (new DataPart($png, 'logo.png', 'image/png'))->asInline();
                $message->addPart($image);
                $logo = 'cid:'.$image->getContentId();
            } else {
                $logo = 'data:image/png;base64,'.base64_encode($png);
            }
        }

        return view('mail.institutional', compact('company', 'title', 'action', 'body', 'url', 'summary', 'logo', 'logoWidth', 'logoHeight', 'preview'))->render();
    }

    private function logo(Tenant $tenant, ?array $issuer): ?string
    {
        if ($issuer !== null && empty($issuer['logo'])) {
            return null;
        }
        try {
            // Portal password recovery has a server-selected tenant but no internal membership.
            $query = DB::table('stored_files as f')->where('f.tenant_id', $tenant->id)
                ->where('f.purpose', FilePurpose::CompanyLogo->value)->whereNull('f.customer_id')->where('f.status', 'ready');
            if ($issuer === null) {
                $query->join('tenant_settings as s', 's.logo_file_id', '=', 'f.id')->whereColumn('s.tenant_id', 'f.tenant_id');
            } else {
                $query->where('f.id', $issuer['logo']['id'])->where('f.sha256', $issuer['logo']['sha256']);
            }
            if (! $file = $query->first(['f.identifier', 'f.disk', 'f.storage_key', 'f.size_bytes', 'f.sha256'])) {
                return null;
            }
            $bytes = $this->files->read($tenant->id, $file->identifier, $file->disk, $file->storage_key, $file->size_bytes, $file->sha256);

            return LogoThumbnail::png($bytes, 256, 108);
        } catch (Throwable) {
            Log::warning('mail.logo_unavailable', ['tenant_id' => $tenant->id]);

            return null;
        }
    }
}
