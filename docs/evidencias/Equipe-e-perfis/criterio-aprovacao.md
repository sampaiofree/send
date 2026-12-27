# Critério de aprovação de certificados e laudos

Verificação local de 26/12/2026 com PHP 8.5.1 do Herd, MySQL 8.4 e Chrome. Referências [D01–D16 e CA-12](../../modulos/administracao/SEND-PRD-Equipe-e-Permissoes-v1.0.md#critério-de-aprovação-de-certificados-e-laudos), RN-ACL-001/002/003/006, RN-CER-008/009 e CT-12/24.

## Configuração e impacto

Apliquei as migrações 235900 e 235901 em `send_test` e `send_dev`. A SEND existente manteve inicialmente a aprovação por serviço. No painel local, a troca para **Por perfil de acesso** pelo proprietário em acesso total mostrou uma pessoa com a permissão e nenhuma revisão aprovada aguardando publicação. Após confirmar, a consulta da empresa registrou `profile`, versão 2, com um evento `certificate.approval_mode_changed` atribuído ao titular. Nenhum perfil ou documento precisou ser alterado.

A categoria **Certificados** mantém `certificates.approve` com descrição conforme o critério. Conferir, aprovar e publicar continuam operações distintas. Em **Administração e equipe**, `technical_authorizations.manage` permite consultar o critério e, por serviço, gerenciar as autorizações individuais. O titular em atuação restrita não pode alterar o critério. Não há novas chaves.

## Testes de regressão

- [Acesso e isolamento](../../../tests/Feature/Authorization/CertificateApprovalModeTest.php) cobre a permissão em ambas as classificações, outros serviços, outra empresa, prévia desatualizada, titular restrito e preservação das autorizações por serviço.
- [Interface](../../../tests/Feature/Authorization/ApprovalModeInterfaceTest.php) e [navegador](../../../tests/Browser/approval-mode.cjs) verificam a confirmação, Escape, retorno à lista de perfis, descrição da permissão e remoção das ações por serviço.
- [Fluxo de documentos](../../../tests/Feature/Certificates/ChecksApprovalMode.php) verifica o PDF conferido, nova aprovação, solicitação em fila, perda de permissão, acúmulo de funções e preservação da revisão publicada.

| Tela com dados fictícios | Desktop | Celular |
|---|---|---|
| Por serviço | [1440 px](aprovacao/servico-1440.png) | [390 px](aprovacao/servico-390.png) |
| Confirmação | [1440 px](aprovacao/confirmacao-1440.png) | [390 px](aprovacao/confirmacao-390.png) |
| Por perfil | [1440 px](aprovacao/perfil-1440.png) | [390 px](aprovacao/perfil-390.png) |

A seleção é uma configuração de acesso. A homologação de competência técnica, modelos e assinatura continua em PV-03/04. Nenhuma intervenção em produção.

## Resultados de 26/12/2026

- `php -v`, `php -m`, `composer validate` e `composer check-platform-reqs --lock` confirmaram a plataforma local de CLI. `vendor/bin/phpunit tests/Unit/PermissionGroupsTest.php` passou com uma asserção. Pint nos arquivos PHP da mudança, `npm run build` e `git diff --check` passaram.
- Usei `PDF_CHROME_PATH` e `PUPPETEER_EXECUTABLE_PATH` com o executável local. Após atingir o limite padrão de 128 MB, executei `php -d memory_limit=512M vendor/bin/phpunit` com PermissionGroupsTest, Feature/Authorization, ServiceCatalogTest, PrivateFilesTest, CertificateDraftTest, DirectOwnerTest e AuditHistoryTest. Dos 156 testes, 150 passaram e seis tiveram conflito de bloqueio do MySQL ao criar sequências de documentos nos dados de teste.
- Reexecutei os seis cenários de CertificateDraftTest sobre obrigações, destinações, acervo, revisão, PDF importado e laudo individual, junto com os 12 testes do critério de aprovação. Resultado de 18 testes aprovados e 280 asserções. A cobertura dos 156 cenários foi obtida em execuções separadas.
