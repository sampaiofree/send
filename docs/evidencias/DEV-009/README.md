# DEV-009 — Cadastro de clientes, contatos e endereços

**Data:** 17/12/2026. **Situação:** implementada localmente, em avaliação técnica e visual.

DEV-008 aprovada técnica e visualmente. Escopo RF-02, CLI-01/02/03, RN-CLI-001–004, RN-TEN-002/003, RN-ACL-001/006 e RN-AUD-001/002/008.

## Cliente e contato em painéis separados

**22/12/2026 · RF-02, RN-CLI-001, ATD-02.** O painel compartilhado **Cadastrar novo cliente** grava os dados e telefones do cliente. **Cadastrar novo contato** no campo **Solicitante** salva e seleciona a pessoa com seus próprios telefones. O cadastro completo em Clientes mantém a inclusão de contatos. Os dois atalhos continuam sujeitos a `customers.manage` em **Cadastros** e às permissões de origem. No novo atendimento, continuam valendo `customer_requests.view` e `customer_requests.manage` em **Solicitações**. Sem alteração de banco ou de permissões.

[CustomerRequestTest](../../../tests/Feature/CustomerRequests/CustomerRequestTest.php) cobre o descarte de contatos enviados indevidamente no cadastro rápido de cliente, a exigência do solicitante, a inclusão pelo atalho próprio e a separação dos telefones. A regressão local em PHP 8.5.1 e MySQL passou com 32 testes e 605 asserções. Pint e as verificações do Composer passaram. A conferência visual fica com o responsável pelo produto.

## Contato no cadastro rápido · 22/12/2026

Registro da versão anterior à separação dos painéis.

O painel **Cadastrar novo cliente** aceita uma pessoa de contato com nome e telefone independente do número geral. O cliente e o contato são gravados juntos com `customers.manage` em **Cadastros** e a autorização do formulário de origem (RF-02, RN-CLI-001, RN-TEN-002/003). Sem migração ou permissão nova.

O [teste da solicitação](../../../tests/Feature/CustomerRequests/CustomerRequestTest.php) verifica a exigência de nome quando há telefone, o número inválido sem gravação parcial, a correção, a separação dos dois telefones e a disponibilidade em **Solicitante**. Um teste local temporário com Chrome, Livewire e MySQL `send_test` conferiu o painel em [desktop](contato-rapido-1440.png) e [celular](contato-rapido-390.png), inclusive abertura por teclado, fechamento sem mudanças, preservação ao pressionar Escape na confirmação, gravação e descarte. A homologação pela SEND segue pendente.

Pint e `git diff --check` passaram nos arquivos alterados. Dos 87 testes de clientes, cadastros rápidos, feedback, solicitações, OS e permissões, 84 passaram na primeira execução. As três falhas passaram na repetição das classes de solicitações e OS, em que o teste de cartões pendentes, aprovado antes, sofreu um deadlock. Houve outras suítes simultâneas em `send_test`. O teste do novo contato passou em todas as execuções.

## Entrega

- `customers`, `customer_contacts` e `customer_locations` conforme a modelagem, com chaves candidatas, índices, enums e FKs compostas. Código interno de cliente único por tenant, código de localização único por cliente/tenant, CPF/CNPJ com índice não único.
- Identificação PF/PJ, nome/razão social, nome fantasia, documento opcional, e-mail, telefone e observações. Validação de dígitos do CPF, CNPJ numérico e CNPJ alfanumérico, normalizando pontuação e caixa. A regra do CNPJ alfanumérico usa módulo 11 e conversão ASCII menos 48, conforme a Receita Federal ([manual de cálculo do DV](https://www.gov.br/receitafederal/pt-br/centrais-de-conteudo/publicacoes/documentos-tecnicos/cnpj/manual-dv-cnpj.pdf)). Trata-se de validação local de formato/dígitos, sem consulta de inscrição ou confirmação de titularidade. Documentos repetidos são admitidos.
- Endereço principal reside em customer_locations.address. customers.primary_location_id referencia a localização do próprio cliente com FK de três colunas. Endereço principal ausente começa com ponteiro nulo; primeira gravação cria uma localização estável com código interno opaco. Edição mantém ID; limpar o endereço conserva o vínculo e grava NULL no JSON. A localização principal é administrada pelo formulário integrado.
- Contatos adicionais com nome, função, e-mail, telefone, observações e situação. O campo modelado is_primary tem default falso; o contato geral da empresa contratante é mantido em customers.email/phone. Localizações adicionais de tipos endereço/unidade, instalação, embarcação e outros, com endereço opcional.
- Menu Clientes e listagem em largura disponível, pesquisa por identificação, documento e contato autorizado, filtros de tipo/situação, ordenação e paginação. Cadastro/edição em página dedicada com seções expansíveis; novos contatos/localizações podem ser incluídos sem sair do formulário. Detalhe com dados, endereço principal e somente abas Contatos e Endereços e instalações, painéis laterais para ações curtas, confirmação para ativação/desativação, avisos de alterações não salvas e feedback nativo Filament. Sem navegação separada para filhos.
- Reutilização de customers.manage, CustomerPolicy, TenantContext e AuthorizationTransaction. Actions consultam novamente o proprietário autorizado. Listagem revalida o Gate inclusive após hidratação Livewire; relação de filhos e mutações validadas com tenant/cliente. Projeção Eloquent bloqueia exclusões usuais e troca de proprietário. Desativar cliente/filho preserva registros e referências, sem alterar automaticamente os estados dos filhos.
- ActivityRecorder acrescenta customer_id composto à trilha, com eventos de criação, edição e mudança de situação. Registra campos relevantes alterados e estados explícitos, sem repetir dados pessoais na auditoria.
- Pendência da DEV-007 resolvida no banco: files_customer_deferred_check substituída por files_customer_fk (tenant_id,customer_id). As finalidades empresariais existentes continuam exigindo customer_id nulo na Policy; um registro associado a cliente válido é recusado por essas autorizações. O cadastro de clientes não amplia a superfície de downloads nem habilita finalidade de cliente.

## Arquitetura e arquivos

| Área | Arquivos principais |
|---|---|
| Banco | `database/migrations/2026_12_17_000012_create_customer_registry.php` |
| Domínio | `app/Models/Customer*.php`, `app/Enums/CustomerPersonType.php`, `app/Enums/CustomerLocationType.php`, `app/Models/Concerns/PreservesCustomerRecord.php`, `app/Models/Builders/CustomerRecordBuilder.php` |
| Validação e ações | `app/Services/Customers/{CustomerData,TaxIdentifier}.php`, `app/Actions/Customers/ManageCustomers.php` |
| Segurança | `app/Policies/CustomerPolicy.php`, `app/Services/Audit/ActivityRecorder.php`, providers, vínculo Tenant.customers |
| Interface | `app/Filament/Resources/CustomerResource.php`, páginas e relation managers, descrições Blade responsivas |
| Testes | `tests/Feature/Customers/`, regressão de FK de arquivo e ajuste do PDF de teste anterior para alocação única do buffer de 20 MiB |

A migration é incremental, com rollback bloqueado se houver clientes cadastrados para preservar histórico. Aplicada no send_test. Para a avaliação visual, após confirmar MySQL 8.4.13, banco local send_dev, usuário send_dev e host local, foram aplicadas as migrations pendentes das etapas já aprovadas (DEV-007 e DEV-008) e DEV-009, sem reset ou exclusão de dados. Nenhuma dependência adicionada e nenhum lockfile alterado nesta tarefa.

## Validação técnica

| Comando / evidência | Resultado |
|---|---|
| php -v / php -m | PHP Herd 8.5.1 e extensões verificadas |
| composer validate --strict | Aprovado |
| composer check-platform-reqs --lock | Aprovado |
| PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" PDF_TEST_REDIS=true php artisan test | **100 testes aprovados, 643 asserções**, 13,08 s |
| MySQL real 8.4.13 | send_test e send_dev verificados |
| vendor/bin/pint --test | Aprovado |
| npm run build | Aprovado (Vite 8.4.4) |
| git diff --check | Aprovado |

A suíte verifica criação e edição integradas, CPF/CNPJ ausente, inválido e alfanumérico, documentos repetidos, manutenção do ID do principal inclusive ao limpar o endereço, rollback de cadastro com localização inválida, validação exibida em formulário e erros de unicidade em painel lateral, pesquisa por contato, filtros de situação, ativação/desativação, preservação dos filhos, recusa de exclusão Eloquent, revogação de permissão em sessão Livewire e URLs cruzadas. No MySQL real, tentativas de relacionamento entre tenants/clientes, endereço principal de outro cliente, código duplicado, arquivo e auditoria associados ao tenant incorreto foram recusadas. O teste de arquivos confirma a FK válida e o download negado pela finalidade empresarial. A suíte inclui Chromium e Redis reais das etapas anteriores. A primeira execução integral alcançou o limite de memória de 128 MiB ao concatenar duas strings grandes no teste de PDF pré-existente; reduzida a alocação para um único buffer, sem alteração do código de produção de PDF ou relaxamento dos requisitos de plataforma. A execução final integral passou com o limite habitual.

## Evidências visuais

Capturas reais do painel Filament com Chromium, tenant local isolado ui-preview-dev009-vwtfpj3k e 12 clientes fictícios (PF e PJ, ativos e inativos, documentos ilustrativos, dois contatos e três tipos de localização no cliente de exemplo). Conexão Herd validada e capturas finais no servidor de desenvolvimento Laravel temporário (PHP Herd) para retirar da imagem apenas a barra de ferramentas injetada pelo Herd. Desktop 1440 px, celular 390 × 844 px, sem overflow horizontal observado; revisão visual das imagens, menu, tabelas, estrutura de formulário, endereço principal, abas, drawer com ações fixas e campos responsivos.

| Tela | Desktop | Mobile |
|---|---|---|
| Listagem | [Listagem desktop](desktop-listagem.png) | [Listagem mobile](mobile-listagem.png) |
| Cadastro | [Cadastro desktop](desktop-cadastro.png) | [Cadastro mobile](mobile-cadastro.png) |
| Detalhe e contatos | [Detalhe desktop](desktop-detalhe.png) | [Detalhe mobile](mobile-detalhe.png) |
| Endereços e instalações | [Localizações desktop](desktop-localizacoes.png) | [Localizações mobile](mobile-localizacoes.png) |
| Painel lateral de localização | — | [Painel lateral mobile](mobile-painel-localizacao.png) |

A conta fictícia usada nas capturas foi desativada ao final, a credencial temporária descartada e o servidor temporário encerrado. Os dados fictícios e seus eventos são preservados para avaliação. A autorização do usuário do navegador deriva sempre do vínculo ativo.

## Pendências

Homologação visual e funcional da DEV-009 pelo desenvolvedor/SEND. A proteção adicional da auditoria contra SQL privilegiado, o motor antimalware e as regras de acesso operacional a arquivos de clientes continuam nas validações apropriadas, conforme documentação anterior. A DEV-010 aguarda autorização específica. Equipamentos, propostas, ordens de serviço e contas de portal pertencem a tarefas futuras.

### Ambiente de homologação Atlas

O tenant fictício habitual `ui-preview-atlas` também foi habilitado para a avaliação interativa. A conta de homologação existente recebeu `customers.manage` exclusivamente nesse vínculo e seis clientes fictícios foram acrescentados, incluindo contatos, endereço principal, instalação e embarcação. A senha existente foi preservada. O comando local `php artisan send:preview --customers` atualiza somente a demonstração Atlas; executado duas vezes, preservou os seis clientes sem duplicação. A permissão efetiva e os relacionamentos foram conferidos no MySQL local.

Acesso: http://send.test/app/ui-preview-atlas/customers

### Ajuste de homologação — código de localização

Conforme revisão do desenvolvedor, o código é automático por cliente e oculto nos formulários e na listagem de localizações. A localização é identificada pelo nome na interface. A migration 000013 adiciona um contador persistente, com reserva sob lock e unicidade composta, preservando os códigos antigos e saltando os já ocupados. O endereço principal novo também recebe LOC-NNN. O formulário de edição e as ações ignoram códigos enviados fora da interface. Os testes verificam a criação consecutiva, clientes independentes, preservação de códigos e colisão com localização inativa legada. As capturas acima registram a interface anterior à revisão; a interface atual está disponível no Atlas.

Validação desta revisão: migration aplicada em send_dev e send_test, 101 testes e 647 asserções aprovadas na suíte integral com Chromium/Redis, Laravel Pint e build frontend aprovados.

### Ajuste de homologação — código interno do cliente

O código do cliente segue o mesmo padrão: CLI-NNN, gerado pelo servidor por tenant, com contador persistente (migration 000014), lock transacional e UQ existente. Códigos antigos permanecem preservados. Nenhum campo de código interno na criação, edição, listagem ou detalhe; entradas de código adulteradas não são utilizadas pela Action. A migração foi aplicada no Atlas local, e a preparação das amostras preservou os registros anteriores. As capturas acima representam o estado antes desses dois ajustes de homologação.

Validação: 102 testes aprovados, 652 asserções, com Chromium e Redis reais; Laravel Pint e build frontend aprovados. Migration aplicada em send_test e send_dev.

### Ajuste de homologação — telefones

Clientes PF/PJ e contatos adicionais compartilham o componente `PhoneFields` e o serviço `PhoneNumbers`. O usuário adiciona quantos números precisar, com seletor pesquisável de países, bandeiras e DDI, Brasil (+55) padrão e campo de dígitos para o número nacional, incluindo DDD quando aplicável. Cada entrada é validada no servidor pela biblioteca giggsey/libphonenumber-for-php 9.0.45, sem consultas externas. Telefones completos e válidos são armazenados em formato internacional e apresentados localmente formatados. A pesquisa considera os números cadastrados. A validação verifica o plano de numeração do país; confirmação de titularidade não faz parte do cadastro.

A migration 000015 acrescenta listas JSON aos clientes e contatos, preservando os valores legados conforme a modelagem. O Atlas foi atualizado com telefones fictícios e continua disponível para homologação. As capturas anteriores documentam o estado visual anterior a esta revisão. Testes de formulários Livewire, múltiplos números, países, pesquisa, validação, auditoria e preservação de dados legados executados no MySQL real. Suíte integral com Chromium e Redis: 105 testes, 702 asserções aprovadas. O teste de PDF acima do limite roda em processo isolado para evitar interferência da memória acumulada na suíte.

### Ajuste de homologação — CPF e CNPJ

O formulário de clientes apresenta o rótulo CPF para pessoa física e CNPJ para pessoa jurídica. A entrada usa teclado numérico, máscara de dígitos e comprimento exato de 11 ou 14 caracteres, respectivamente, incluindo validação no servidor Filament e dos dígitos verificadores na Action. O documento continua opcional e o armazenamento normalizado e índice existente são preservados. Por compatibilidade com a arquitetura já registrada, CNPJs alfanuméricos existentes continuam preservados em edições e a validação de domínio continua reconhecendo esse formato; novos preenchimentos do formulário exigem dígitos. Testes exercitam CPF válido, comprimentos incorretos, letras, dígitos verificadores inválidos e edição de CNPJ alfanumérico existente.

Validação desta revisão: 106 testes, 750 asserções, com MySQL, Chromium e Redis; Pint e build frontend aprovados.

### Complemento de validação — códigos de localização e concorrência

A implementação do commit `fdaf541` atende RF-02, RN-CLI-001–003 e CLI-02/03. O código LOC-NNN é alocado no servidor a partir do contador persistente por cliente, dentro da transação que adquire o lock exclusivo da linha do tenant antes de consultar o cliente. A constraint única `(tenant_id, customer_id, code)` protege o banco inclusive de escritas concorrentes. O teste de integração com duas conexões MySQL independentes mantém a primeira transação aberta e confirma que a segunda recebe timeout de lock no `SELECT ... FOR UPDATE` do tenant, antes de alocar o código. Uma nova tentativa na conexão original obtém o próximo código, mesmo após desativar a primeira localização; o contador e o código original são conferidos. O teste de constraints também tenta inserir um código duplicado diretamente no MySQL e verifica a recusa. A interface real de criação e a listagem contextual verificam a ausência do campo e do código e a presença do nome. Os testes foram executados em `send_test`, com rollback das fixtures.

Validação específica: 14 testes, 196 asserções aprovadas. Pint dos arquivos alterados e build frontend aprovados.

A execução integral no diretório de trabalho compartilhado, que também continha alterações de equipamentos em andamento, registrou 108 testes aprovados e quatro falhas: uma conversão de enum em AssetTypeTest e três deadlocks no seeder de permissões. A suíte específica de clientes foi executada separadamente com sucesso. A revisão não inclui alterações na etapa de equipamentos.
