# Aceite obrigatório para criar a OS

**23/12/2026 · Desenvolvimento local · RN-OS-002, RN-PRO-006/009, RN-EXE-005, CA-03, CT-04/08, CA-ATD-04/09**

O primeiro aceite válido gera automaticamente uma única OS em rascunho em todas as empresas. Se houver vínculo anterior válido, a conversão usa a mesma OS. A liberação manual continua separada e atribui o número da OS. A proposta direta continua disponível nos fluxos previstos.

## O que verificar

| Cenário | Resultado esperado | Cobertura |
|---|---|---|
| Empresa sem configuração ou com valor antigo desativado | A tela Empresa não oferece a opção. Mesmo o proprietário não pode abrir OS diretamente nem forçar uma revisão sem aceite. | [Integração comercial](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) |
| Tentativa de criação ou vínculo manual | A rota de criação e as ações de Atendimentos, OS, recebimentos e proposta foram removidas. O servidor recusa novas OS sem revisão aprovada e decisão correspondente. | [Policy](../../../app/Policies/WorkOrderPolicy.php) e [gravação](../../../app/Models/Builders/WorkOrderBuilder.php) |
| Recebimento anterior ao aceite | A custódia começa na solicitação e continua na OS sem repetir a entrada. Recusa ou vencimento não geram OS. | [Custódia](../../../tests/Feature/Custody/AssetCustodyTest.php) e [concorrência](../../../tests/Feature/CustomerRequests/RequestConversionConcurrencyTest.php) |
| Rascunho direto antigo | Consulta e devolução continuam disponíveis. Sem aceite, bloquear novas entradas e a liberação inicial. Preservar documentos, números e vínculos históricos. | [Integração comercial](../../../tests/Feature/Proposals/CommercialIntegrationTest.php) e [liberação](../../../app/Services/WorkOrders/CommercialReleaseGuard.php) |
| Revisões e novas tentativas | Manter a identidade da OS, a revisão de origem e o histórico de aceites. Não duplicar liberação ou numeração. | [Concorrência da OS](../../../tests/Feature/WorkOrders/WorkOrderConcurrencyTest.php) |

## Permissões e dados

O registro usa `proposals.record_decision` em **Propostas comerciais**. O planejamento e a liberação usam `work_orders.manage` e `work_orders.release` em **Ordens de serviço**. A custódia mantém `asset_custody.record` em **Recebimento e execução**. A permissão `company.manage` em **Configurações da empresa** não dispensa o aceite. Nenhuma chave ou atribuição foi criada ou removida.

A coluna `tenant_settings.requires_approved_proposal` permanece no esquema por compatibilidade histórica e deixou de controlar o sistema. Não houve migração de dados. Nenhum aceite retroativo foi criado.

## Verificação local

Ambiente de teste com PHP 8.5.1, MySQL 8.4 em `send_test` e Chrome local. A homologação operacional com a SEND permanece pendente.

- `php -v`, `php -m`, `composer validate` e `composer check-platform-reqs --lock` confirmaram a plataforma local e os requisitos do lockfile.
- `php -d memory_limit=512M vendor/bin/phpunit` com `PDF_CHROME_PATH` e `PUPPETEER_EXECUTABLE_PATH` apontando para o Chrome instalado. O primeiro conjunto abrangeu 81 testes de custódia, execução, certificados e concorrência da OS. O segundo selecionou 80 testes de OS, conversão, proposta, acesso, configurações, arquivos e interface. Dois testes de concorrência da OS estavam nos dois conjuntos.
- O teste de revisão que excedeu o tempo de sincronização passou na repetição. Após corrigir as condições gerais da proposta fictícia e a preparação dos padrões comerciais, repetir o teste afetado pela disputa de bloqueio do MySQL e ajustar o bloco Blade de consulta do pedido vinculado, a rodada final dos dez cenários críticos passou com 352 asserções. A verificação cobre o bloqueio de revisão sem aceite, o proprietário com configuração antiga desativada, o aceite em paralelo, os vínculos legados e a liberação.
- `vendor/bin/phpunit tests/Unit/PermissionGroupsTest.php` passou. Somando as rodadas e descontando repetições, 160 testes distintos tiveram resultado positivo. A suíte completa não foi executada.
- [Descarte de alterações](../../../tests/Browser/discard-changes.cjs) em Empresa, com 1440 e 390 px, teclado, Escape, proteção ao recarregar e saída confirmada com navegação lenta. O cenário usa HTML autenticado gerado pelos testes locais.
- `vendor/bin/pint --test` nos arquivos PHP da mudança, `npm run build` e `git diff --check` passaram. `php artisan route:list --path=work-orders --except-vendor` confirmou a ausência da rota de criação.
