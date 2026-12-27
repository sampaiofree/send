<?php

namespace App\Filament\Support;

use App\Enums\IntegrationChannel;
use App\Enums\PermissionKey;
use App\Models\DocumentSequence;
use App\Models\Role;
use App\Models\TenantIntegration;
use App\Models\TenantSetting;
use App\Services\Company\CompanyReadiness;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;

final readonly class SettingsNotices
{
    public function __construct(private TenantContext $context) {}

    /** @return array<string, array{level: string, message: string}> */
    public function forNavigation(): array
    {
        // Template access alone does not authorize reading the company's integration status.
        $company = Gate::allows(PermissionKey::CompanyManage->value);
        $setup = app(CompanyReadiness::class);
        if (! $company && ! $setup->required()) {
            return [];
        }

        $attributes = request()->attributes;
        $scope = [$this->context->tenantId(), $this->context->membership()->id, $this->context->actingRoleId()];
        $cached = $attributes->get(self::class);
        if (($cached['scope'] ?? null) === $scope) {
            return $cached['notices'];
        }

        $notices = $company ? $this->companyNotices() : [];
        if ($setup->required()) {
            if ($company) {
                $steps = $setup->steps();
                if (! $steps['company']) {
                    $notices['company'] = [
                        'level' => 'danger',
                        'message' => 'Para iniciar atendimentos, '.lcfirst(self::companyGuidance($setup)),
                    ];
                } elseif (! $steps['storage']) {
                    $notices['company'] = [
                        'level' => 'danger',
                        'message' => 'Verifique o armazenamento privado na Visão geral antes de iniciar atendimentos.',
                    ];
                }
            }
            if (Gate::allows('viewAny', DocumentSequence::class)) {
                if (! $setup->steps()['numbering']) {
                    $notices['numbering'] = [
                        'level' => 'danger',
                        'message' => 'Confirme a numeração de atendimentos ou importe o modelo. Após o primeiro atendimento, essa série ficará fixa.',
                    ];
                } else {
                    $enabled = DocumentSequence::query()->where('active', true)->whereNotNull('issuance_scope')
                        ->where('issuance_paused', false)->whereIn('document_type', ['certificate', 'report'])
                        ->distinct()->count('document_type');
                    if ($enabled < 2) {
                        $notices['numbering'] = [
                            'level' => 'warning',
                            'message' => 'Confira as séries de certificados e laudos antes de emitir os documentos que sua empresa utiliza.',
                        ];
                    }
                }
            }
            if (Gate::allows('create', Role::class) && ! Role::query()->where('active', true)->exists()) {
                $notices['roles'] = [
                    'level' => 'info',
                    'message' => 'Defina perfis de acesso para a equipe na aba Perfis.',
                ];
            }
        }

        $attributes->set(self::class, compact('scope', 'notices'));

        return $notices;
    }

    public static function companyGuidance(CompanyReadiness $setup): string
    {
        $fields = collect($setup->pendingCompanyFields());

        return ($fields->count() === 1 ? 'Revise o campo ' : 'Revise os campos ').$fields->join(', ', ' e ').'.';
    }

    private function companyNotices(): array
    {
        $notices = [];
        $defaults = TenantSetting::proposalDefaults();
        if (! array_any($defaults, fn ($text) => is_string($text) && mb_trim($text) !== '')) {
            $notices['proposal'] = [
                'level' => 'info',
                'message' => 'Defina textos opcionais para preencher novas propostas automaticamente.',
            ];
        }

        $communications = $this->communications();
        if ($communications !== null) {
            $notices['communications'] = $communications;
        }

        return $notices;
    }

    public function forget(): void
    {
        request()->attributes->remove(self::class);
    }

    /** @return array{level: string, message: string}|null */
    private function communications(): ?array
    {
        $active = TenantIntegration::query()->where('enabled', true)
            ->get(['channel', 'verified_at', 'last_test_result']);

        if ($active->isEmpty()) {
            return [
                'level' => 'warning',
                'message' => 'Para enviar mensagens pelo sistema, configure ou habilite um canal em Integrações.',
            ];
        }

        $untested = $active->whereNull('verified_at');
        if ($untested->isEmpty()) {
            return null;
        }

        $failed = $untested->where('last_test_result', 'failure');
        $channels = $failed->isEmpty() ? $untested : $failed;
        $label = $channels->count() > 1 ? 'e-mail e WhatsApp'
            : ($channels->first()->channel === IntegrationChannel::Smtp ? 'e-mail' : 'WhatsApp');

        return $failed->isEmpty()
            ? ['level' => 'warning', 'message' => "Teste a conexão de {$label} em Integrações."]
            : ['level' => 'danger', 'message' => "Falha no teste de {$label}. Revise as configurações em Integrações."];
    }
}
