# Configuração inicial e primeira proposta

Verificação local de 26/12/2026 em PHP 8.5.1, MySQL de testes e Chrome. A [configuração inicial](../../planejamento/primeiro-deploy.md#3-cadastro-da-empresa-e-primeiro-acesso) complementa DEV-006, DEV-044 e DEV-ATD, com RN-ACL, RN-NUM-001 a 008, RN-PRO-004/005 e CA-01 de Equipe e permissões.

## Experiência por perfil

| Estado | Computador | Celular |
|---|---|---|
| Cadastro incompleto e serviço ainda indefinido | [1440 px](pending-1440.png) | [390 px](pending-390.png) |
| Novo atendimento disponível e seção recolhida | [1440 px](ready-1440.png) | [390 px](ready-390.png) |

As imagens usam empresa fictícia e perfil com acesso às cinco etapas. O [teste no Chrome](../../../tests/Browser/company-setup.cjs) confere largura, estados, links, Enter, Espaço, Tab e avisos de Empresa e Numeração no menu. Para gerar as capturas, definir `SEND_SETUP_SCREENSHOTS` com o caminho desta pasta ao executar [CompanySetupTest](../../../tests/Feature/Filament/CompanySetupTest.php).

## Cenários verificados

- [Requisitos](../../../tests/Feature/Company/CompanyReadinessTest.php) cobrem a validação dos dados obrigatórios, compatibilidade, serviço sem equipamento, troca de empresa, falta de verificação remota, atalhos de criação, retorno idempotente e continuidade das fichas existentes.
- [Modelos opcionais](../../../tests/Feature/Filament/SetupTemplatesTest.php) cobrem confirmação manual, importação, preservação de série personalizada e de perfil inativo, isolamento, delegação, vencimento da verificação e limpeza do arquivo temporário. O disco remoto foi simulado. [DirectOwnerTest](../../../tests/Feature/Platform/DirectOwnerTest.php) verifica a criação sem perfis, o primeiro número 1 e o bloqueio da edição após uso.
- [Primeira proposta](../../../tests/Feature/Company/FirstProposalTest.php) cadastra a empresa, troca a senha inicial e registra os dados da empresa, a categoria, o serviço, o tipo compatível, o cliente e o solicitante. O proprietário confirma manualmente a série AT-45. O primeiro atendimento recebe essa referência. A proposta a herda na emissão. O teste abre o PDF gerado pelo Chrome, verifica páginas, SHA-256 e estado de aprovação pendente. Não há perfis, textos padrão, canal configurado ou envio externo.
- Na SEND local, a conferência encontrou uma empresa anterior à mudança com série própria e sem serviços. A criação temporária de categoria, serviço e tipo compatível confirmou as mudanças nas etapas de catálogo e equipamento. A transação foi revertida e o estado anterior foi conferido. A emissão foi testada separadamente na base de testes.

## Validação local

A migration aditiva `2026_12_26_235902_add_company_setup_to_tenants` foi aplicada isoladamente em `send_dev` e `send_test`. Os dois campos novos ficam nulos nas empresas existentes. A revisão não adiciona permissões. A verificação manual e a numeração usam **Configurações da empresa**. Perfis e delegação usam **Administração e equipe**.

A execução inicial da bateria ampliada registrou conflitos de bloqueio no MySQL de testes. A repetição isolada de DirectOwnerTest e DocumentNumberingTest passou com 29 testes e 481 asserções. Na repetição completa da seleção, **175 testes e 2.479 asserções passaram**. O conjunto central de 51 testes está incluído nessa contagem. Também passaram Pint nos arquivos PHP da entrega, `node --check tests/Browser/company-setup.cjs`, `npm run build` e a verificação de espaços do Git nos arquivos acompanhados.

Para repetir a seleção em zsh no ambiente local com Chrome instalado, use o comando abaixo.

```sh
PDF_CHROME_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' php -d memory_limit=512M vendor/bin/phpunit tests/Feature/Company tests/Feature/Filament/{CompanySetupTest,SetupTemplatesTest,SettingsNoticesTest,AuditHistoryTest,CompanyLocationTest,ShellAccessTest}.php tests/Feature/Authorization/{EmployeeAccessInterfaceTest,TeamSettingsTest,RbacTest}.php tests/Feature/Platform tests/Feature/Numbering/DocumentNumberingTest.php tests/Feature/CustomerRequests/{CustomerRequestTest,SaveAndGenerateProposalTest}.php tests/Feature/Proposals/ProposalDraftTest.php tests/Unit/PermissionGroupsTest.php
```

## Pendente no piloto

Conferir a série e o primeiro número livre com o responsável, testar agendador e cache compartilhado com o armazenamento remoto real e repetir o percurso na hospedagem. Homologar os perfis, as condições de emissão e os canais de comunicação com a empresa. A liberação do atendimento não comprova entrega de mensagens, disponibilidade do renderizador na hospedagem ou aprovação técnica.
