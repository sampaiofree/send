# Arquitetura projetada e registros técnicos

> Registro das etapas anteriores. As datas, resultados e limites referem-se à época de cada entrega. Consulte o [estado atual](../planejamento/estado-atual.md) antes de planejar trabalho.

## 4. Organização das pastas

```text
app/
  Actions/
    Customers/
    Assets/
    Proposals/
    WorkOrders/
    Executions/
    Discrepancies/
    Certificates/
    Portal/
  Models/
  Enums/
  Policies/
  Services/
    Tenancy/
    Authorization/
    Numbering/
    Documents/
    Specifications/
    DueDates/
    Audit/
  Data/                       # DTOs somente quando úteis
  Events/
  Listeners/
  Jobs/
  Http/
    Controllers/Portal/
    Controllers/Public/
    Middleware/
    Requests/
  Filament/
    Admin/                    # administração global
    App/                      # gestão da empresa
  Livewire/Portal/
  Providers/Filament/
config/
  certificates.php
  filesystems.php
  queue.php
  tenancy.php
resources/
  views/
    portal/
    public/
    documents/
      proposals/
      work-orders/
      certificates/pressure-gauge/v1/
  css/
  js/
routes/
  web.php
  console.php
  portal.php                  # registrado explicitamente
  public.php                  # registrado explicitamente
database/
  migrations/
  factories/
  seeders/
tests/
  Unit/
  Feature/
    Tenancy/
    Authorization/
    Customers/
    Assets/
    Proposals/
    WorkOrders/
    Executions/
    Certificates/
    Portal/
    Concurrency/
```

| Job proposto | Idempotência / resultado |
|---|---|
| `RenderCertificateCandidate` | revisão + hash do conteúdo + template; candidato privado |
| `RenderCommercialDocument` | revisão + hash; PDF candidato para emissão formal |
| `BuildCertificateZip` | solicitação + escopo + seleção; ZIP privado de curta retenção |
| `ReconcileDocumentArtifacts` | identificar arquivos órfãos, jobs abandonados e inconsistências; não apagar sem política |

### Registro DEV-007 — armazenamento privado e auditoria

- Disco dedicado `private`, fora da raiz de arquivos servíveis do disco local, com abstração Storage e configuração `PRIVATE_FILESYSTEM_DISK`. S3 requer instalação e configuração futura do adaptador, bucket privado e validação operacional.
- Upload/download autenticados por finalidade e vínculo ativo, UUID de acesso, chave construída no servidor, hash conferido na gravação e na leitura, resposta privada. PNG/JPEG decodificáveis, máximo de 2 MiB para logo e 10 MiB para evidência, limite de 16 milhões de pixels. Tipos adicionais e motor antimalware aguardam definição operacional.
- Logo atualizado junto à metadata e à auditoria, preservando arquivos anteriores. Compensação de falha na escrita e no commit. Falha de limpeza ou interrupção abrupta pode deixar objeto órfão privado. Conciliação operacional futura sem exclusão automática.
- Auditoria de papéis, atribuições, autorizações técnicas, autenticação e arquivos, preservando eventos anteriores. Contexto de jobs por IDs explícitos, revalidação de vínculo e limpeza em finally. A fila Redis já usa after_commit.
- RN-TEN-003/006, RN-AUD-001/002/004/008, RF-01/15, CA-01. Proteção MySQL adicional e homologação de interfaces reais sujeitas às validações registradas no relatório DEV-007.

### Registro DEV-008 — prova de PDF e QR

- Browsershot 5.5.5, Puppeteer 26.3.0, QR Endroid 6.4.0, FPDI 2.6.12/FPDF 1.9.0 aprovados para a prova local após resolução do Composer em PHP 8.5.1. Template Blade `pdf.demo-v1` registrado explicitamente e DTO fictício congelado. Sem editor ou template fornecido por tenant.
- Render A4 por Chromium com sandbox padrão, JavaScript desativado, imagens PNG incorporadas, CSP e bloqueio de recursos locais, remotos e navegações não autorizadas. O worker de produção deve ter isolamento de processos, filesystem e rede, fontes homologadas e limites de CPU/memória.
- PDF válido até 20 MiB/100 páginas para a prova. Ação de geração privada com autorização `templates.manage`, somente local/teste, e armazenamento `demo_pdf` na estrutura da DEV-007. UUID de solicitação, fingerprint de entrada/template e unicidade por tenant dão idempotência persistente, inclusive após retry. Escrita em chave aleatória e verificação SHA-256 antes do commit.
- Job Redis após commit, timeout 75 s (render 60 s), retry_after 90 s e contexto explícito com limpeza. Teste com worker Laravel e Redis real executou dois tenants e repetiu o primeiro job sem duplicar o arquivo. CI recebeu serviço efêmero Redis para repetir o teste.
- Serviço QR local usa UUIDs v4 reservados exclusivamente à demonstração e URL base configurável. Página pública local/teste com dados fictícios, noindex, no-store, throttle e nenhum download público. Leitura dos QR nas páginas rasterizadas confirmada.
- FPDI cria uma nova cópia de um PDF externo estático compatível com página adicional de QR demonstrativo. Formulários, campos de assinatura, permissões, revisões incrementais e formatos não reconhecidos são rejeitados preventivamente. Uma amostra PKCS#7 com assinatura criptograficamente válida foi rejeitada e preservada. PV-04/05/06 e antivírus permanecem pendentes para emissão real.
- Relatório, limites, resultados e evidências em `docs/evidencias/DEV-008.md`. A prova não introduz entidades de certificado, cálculo metrológico ou autorização de publicação.

### Registro DEV-009 — cadastro de clientes

- Resource Filament `CustomerResource` no painel empresarial, menu **Clientes**, listagem com busca por nome/razão social, código, documento normalizado e contatos, filtros PF/PJ e situação, ordenação e paginação. Cadastro e edição integrados em página dedicada sob demanda; seções expansíveis para novos contatos/localizações, detalhe com dois gerenciadores contextuais e formulários laterais nativos. Sem itens de navegação separados para filhos.
- `CustomerPolicy` reutiliza customers.manage e vínculo ativo; autorização revalidada em mount/hydrate e em Action. `PreservesCustomerRecord` mantém global scope e bloqueia exclusões e troca de proprietário nas mutações Eloquent usuais. `ManageCustomers` usa AuthorizationTransaction para validação e integridade das relações, endereço principal de fonte única e auditoria atômica. CPF/CNPJ numérico ou CNPJ alfanumérico validado por dígitos verificadores, sem consulta de inscrição na Receita Federal.
- Chaves compostas de cliente/localização, referências de arquivos e auditoria adicionadas juntas nas migrations. Permissão de acesso a arquivos empresariais continua restrita ao escopo original. Nenhuma entidade ou vínculo de portal foi antecipado.
- Evidências desktop/mobile reais em `docs/evidencias/DEV-009/`; relatório em `docs/evidencias/DEV-009/README.md`. DEV-008 aprovada técnica e visualmente, DEV-009 em revisão.

### Registro DEV-010 — tipos técnicos versionados

- `AssetTypeResource` em Configurações, com listagem, páginas dedicadas de criação/edição, campos reordenáveis e prévia interativa. Permissão existente `asset_types.manage`, `AssetTypePolicy` e contexto de vínculo ativo.
- `SaveAssetType` obtém lock do tenant e do tipo, revalida a permissão, compara a versão informada pelo editor com a versão vigente e grava a nova definição, ponteiro e auditoria na mesma transação. A unicidade da versão por tipo é garantida no MySQL; as FKs compostas vinculam tipo, versão e autor ao tenant correto.
- `SpecificationValidator` centraliza a normalização de schema e a validação das especificações contra a versão explícita. Valores inteiros e decimais são strings, comparados pelo BigDecimal do Brick Math já presente no Laravel. A definição usa somente tipos declarativos e preserva a representação decimal. A futura DEV-011 deverá utilizar a versão associada ao equipamento.
- Versões imutáveis pelas operações Eloquent de atualização e exclusão. O bloqueio adicional por trigger no MySQL exigiria privilégios indisponíveis no ambiente aprovado. A proteção contra escrita SQL direta fica sujeita à configuração de privilégios do ambiente de implantação.
- Relatório e capturas desktop/mobile em `docs/evidencias/DEV-010/`. DEV-011 depende de homologação.

### Registro DEV-011 — equipamentos e instrumentos

- `AssetResource` no painel empresarial, menu Equipamentos e Instrumentos, com listagem, páginas dedicadas de cadastro/edição/detalhes e gerenciador contextual em CLI-02. O parâmetro de cliente preseleciona um registro ativo do tenant e é validado novamente na Action. O formulário de campos comuns e técnicos pode ser reutilizado em futuras entradas autorizadas.
- `SaveAsset` reutiliza `AuthorizationTransaction`, `SpecificationValidator::values()`, `AssetPolicy`, permissão existente `assets.manage` e `ActivityRecorder`. O contador interno, as relações, a situação e a auditoria são persistidos sob lock de tenant. A Action compara a versão exibida com a versão vigente para novos vínculos e com a versão registrada para edições do mesmo tipo. Em conflito, preserva os valores no formulário e requer atualização explícita dos campos; as definições idênticas retêm os valores anteriores. Troca de tipo exige confirmação e preserva a versão e especificações anteriores na auditoria.
- FKs compostas garantem o pertencimento ao tenant, cliente e tipo corretos. Novos vínculos com entidades inativas são recusados; vínculos existentes permanecem consultáveis. A busca por TAG ou série dentro do cliente é um alerta com confirmação e rechecagem transacional. Alterações de situação usam confirmação nativa e auditoria; exclusões físicas pelo fluxo Eloquent são bloqueadas.
- Evidências, comandos executados e resultados em [DEV-011](../evidencias/DEV-011/README.md). Homologação técnica e visual pendente.

### Ajuste de homologação DEV-011 — identificação e especificações independentes

- O formulário básico seleciona cliente e tipo e grava a versão vigente sob lock no cadastro, independentemente de valores técnicos. Editar identificação preserva a versão e os valores existentes quando o tipo é mantido. A troca explícita de tipo continua auditada e confirmada.
- `EditAssetSpecifications` tem entrada na seção própria do detalhe e usa a permissão `assets.manage` com `AssetPolicy`. `SaveAsset::saveSpecifications()` revalida a permissão, bloqueia alterações concorrentes de versão ou valores e registra o antes/depois na auditoria. `SpecificationValidator::values()` mantém o modo completo por padrão para a futura conferência/aprovação e valida apenas os valores fornecidos quando chamado em modo parcial pelo cadastro.
- A inserção Eloquent sincroniza o atributo original `tenant_id` somente após validar e atribuir o tenant pelo TenantContext. Isso permite ao observador Filament no evento `created` resolver a relação de propriedade com a verificação original intacta. O fluxo HTTP de criação e os testes de isolamento foram repetidos.
- A tabela `assets`, os schemas imutáveis e as FKs existentes dão suporte ao cadastro básico e à complementação técnica. A modelagem conceitual da custódia foi ajustada para permitir evento anterior à execução; a sua implementação pertence à DEV-017.

### Cadastros rápidos compartilhados

RF-02, RF-03, RF-04, RF-06, RN-CLI, RN-ATV, RN-SRV, RN-OS-003/004 e UX-16. O componente `App\Filament\Support\RegistrationActions` fornece os cinco painéis de cadastro e a seleção no campo de origem. `RegisterFormOption` exige um `RegistrationContext` para autorizar cada gravação sob bloqueio do tenant antes de chamar as ações de domínio. As regras específicas do rascunho ficam em `WorkOrderRegistration`. Consulte o [guia de integração com exemplos e testes](../engenharia/Cadastros_Rapidos_Filament.md).

### DEV-014 — liberação de OS direta

RF-06, RN-OS-001–010, RN-NUM, RN-ACL, RN-AUD e ADR-01 a ADR-04. A aplicação disponibiliza o fluxo apenas em testes e em demonstrações locais com `ui.preview_enabled` e slug iniciado por `ui-preview-`. G02 e G03 permanecem abertos.

- `WorkOrderPolicy` consulta as permissões efetivas do vínculo no `TenantContext`. Gerenciar rascunhos exige `work_orders.manage`. Atribuir outra pessoa exige também `work_orders.assign`. A liberação exige `work_orders.release`. Um liberador pode conferir o plano sem permissão de edição.
- `SaveDirectWorkOrder` grava a identidade e a revisão 00 em rascunho. `ResolvePlanning` resolve os vínculos dentro da empresa e do cliente, valida dados e compatibilidade e monta os dados da revisão. As operações usam `AuthorizationTransaction`, com bloqueio do tenant, seguido da OS, revisão, itens e cadastros necessários. O formulário usa uma impressão SHA-256 do planejamento salvo, protegida pelo Livewire, para detectar alterações entre a leitura e a gravação.
- `ReleaseWorkOrder` repete as validações sob bloqueio, registra a autorização para o escopo salvo e chama `DocumentNumberAllocator::assignToWorkOrder`. O caminho é restrito à liberação, usa a sequência ativa de OS e a chave interna `work-order.{id}.release.0`. A configuração padrão só é criada na ausência de qualquer sequência de OS. Um vínculo legado indefinido, sequência pausada ou inativa, colisão ou chave já consumida interrompe a primeira liberação. A permissão de configurar numeração continua separada.
- Número, contador, autorização, snapshots, estado e auditoria são confirmados juntos. Uma repetição autorizada para OS já aberta retorna a mesma OS. O registro de autorização conserva horário ocorrido em UTC, horário do lançamento, referência e responsável pelo registro. O histórico de auditoria identifica empresa, cliente, ator e revisão.
- As consultas de revisão liberada usam o snapshot. Os modelos e o builder Eloquent protegem o planejamento liberado contra edições e exclusões, inclusive em lote. Apenas itens em rascunho podem ser removidos. As garantias contra alterações históricas são do fluxo da aplicação. SQL administrativo direto permanece fora desse fluxo.


### DEV-015 — Central da OS e visita técnica

- `WorkOrderPolicy` admite a consulta de OS liberadas por `executions.record`. Rascunhos continuam restritos à gestão/liberação. `ServiceExecutionPolicy` associa a visita à OS autorizada e controla o registro pelo técnico responsável ou por quem possui também `work_orders.assign`.
- `RecordServiceExecution` registra a visita e suas transições reais em transação com o bloqueio do tenant e da OS. O vínculo com cliente e revisão liberada deriva da OS, e o local e o responsável são revalidados no servidor. A chave UUID do formulário evita duplicidade e as datas de ocorrência em UTC preservam a data de lançamento. A primeira visita iniciada avança a situação operacional da OS. Os eventos de visita e de início da OS são auditados no mesmo commit.
- A revisão e o planejamento liberados continuam protegidos. A mudança operacional é restrita à transição de aberta para em execução. A consulta utiliza o snapshot de planejamento. A DEV-015 registra a conclusão do atendimento independentemente dos controles de item, custódia, aprovação e encerramento geral.
- OS-02 e EXE-01 ficam restritas a testes e demonstração local. A confirmação compartilhada de alterações pendentes foi exercitada no navegador em desktop e celular, inclusive com navegação lenta. G02/G03 continuam pendentes.


### DEV-016 — Registro individual da execução

- `RecordExecutionItem` usa o contexto do tenant e bloqueio da OS. Resolve a revisão liberada, correspondência com previsão genérica, serviço, ativo e atendimento. A criação do contexto de atendimento e do item ocorre na mesma transação. A chave UUID do formulário torna o registro idempotente. A identificação, o serviço real e os snapshots ficam vinculados à ocorrência. Repetições são registros novos.
- Diferenças de serviço, ativo, quantidade, modalidade ou compatibilidade e não execução são registradas com motivo e referência ao item afetado. A distinção entre identificação genérica e adicional preserva as quantidades planejadas. A resolução comercial/técnica permanece nas etapas próprias.
- Os estados do serviço são pendente, em execução, executado, não realizado e interrompido. As informações reais da ocorrência e a data do registro ficam distintas. Registros técnicos manuais usam versões com hash e motivo para correção, e sua projeção atual está vinculada ao próprio item.
- Os arquivos de execução são armazenados pelo serviço de arquivos privados, com vínculo explícito à ocorrência e ao cliente, autorização revalidada no download e integridade por hash. O upload suporta foto PNG/JPEG, planilha XLSX/XLSM e PDF para evidência no ambiente fictício. As planilhas são armazenadas como arquivos e macros nunca são executadas. A validação operacional de antimalware real continua sujeita à implantação homologada.
- O fluxo principal da OS fornece ações individuais por planejamento e por serviço efetivo. A homologação da DEV-016 eliminou o cadastro separado de atendimento e a seleção do agrupamento. O contexto interno da execução é criado automaticamente em conjunto com a ocorrência individual. Os registros de atendimento anteriores são preservados. A edição de especificações permanentes reutiliza a página de cadastro de equipamentos.

### DEV-017 — Custódia física por equipamento

- `RecordAssetCustody` valida a permissão efetiva, a solicitação ou OS, os ativos do cliente e as transições sob bloqueio do tenant, da origem e dos ativos em ordem de ID. Uma entrada aberta bloqueia qualquer nova entrada do ativo. A chave UUID permite repetir a submissão de um lote sem duplicação. A gravação e a auditoria de todos os eventos são atômicas. Cada evento preserva a identificação disponível no momento do registro.
- `AssetCustodyEventPolicy` controla consulta e registro conforme o contexto autorizado. A permissão `asset_custody.record` permite a custódia antes do aceite em conjunto com `customer_requests.view`, sem exigir preços. O cadastro de ativo exige a permissão própria. A OS admite consulta em rascunho e devolução mesmo no legado. As permissões de gestão, liberação e execução da OS são independentes. A execução em campo permanece possível sem custódia.
- `PrivateFiles::recordCustodyEvidence` permite evidência privada compartilhada pelos equipamentos de uma submissão, com validação de tipo, cliente, hash e vínculo. O download revalida a autorização de consulta do evento.
- REC-01 utiliza os painéis laterais de cadastro rápido e a proteção de descarte compartilhada. A listagem, a execução, os históricos e o encerramento usam `CustodyHistory`, projeção da origem e do vínculo aceito por empresa e cliente. O fluxo operacional mantém o isolamento e a restrição a testes e demonstrações locais conforme G02/G03.

### DEV-018 — Previsões de próxima intervenção

- `NextIntervention` valida os campos estruturados no contexto do item efetivamente executado em equipamento identificado. A data de referência é a do serviço, a periodicidade é opcional e a origem é requerida quando há data ou periodicidade. A divergência entre periodicidade e data informada exige justificativa.
- `RecordExecutionItem` inclui a previsão no versionamento imutável já existente, usando a transação de autorização, fingerprint do item e hash do conteúdo. As versões técnicas preservam a definição anterior inclusive quando a data é retirada.
- `CurrentDueDateQuery` consulta cada ativo autorizado e agrupa por serviço, usando data da ocorrência e horário real quando disponível. Registros tardios, datas indefinidas e empates não fazem regressão silenciosa de prazo. A data prevista é classificada no fuso da empresa e exibida como previsão sem confirmação técnica.
- O histórico confirmado e o vínculo à revisão documental seguem a seção 12 da modelagem, após as etapas de revisão e aprovação. A DEV-018 não antecipa publicação, confirmação técnica ou a política definitiva de PV-08. Reutiliza os índices e tabelas das etapas anteriores.

### DEV-019 — Identidade e rascunho documental

- `SaveCertificateDraft` usa a transação de autorização e bloqueio do item de execução para a criação idempotente do certificado principal. A revisão 00 captura dados do emissor, cliente, equipamento, serviço, versão técnica e definição de próxima intervenção. Os dados do equipamento na ocorrência são preservados, aproveitando complementações do schema técnico correspondente quando ainda vinculado ao ativo. A gravação valida o conteúdo manual sem recalcular metrologia e compara o hash esperado do rascunho para evitar sobrescrita concorrente.
- `CertificatePolicy` aplica as permissões documentais do RBAC ao tenant ativo. A consulta e edição de rascunho são disponibilizadas exclusivamente em testes e demonstrações locais. A revisão e identidade usam FKs compostas e limite de estado de rascunho no MySQL.
- `PressureGaugeTemplate` disponibiliza a chave Blade de código conhecida, versão, schema e checksum. `PdfRenderer::renderCertificateDraft` reutiliza a execução restrita do Chromium, com validação de integridade estrutural do PDF. A rota de prévia autentica, revalida autorização e tenant, responde com PDF em memória sem cache, número ou token público, e sinaliza falha recuperável. A prévia renderiza somente os dados gravados no rascunho.
- O catálogo de serviço reutiliza a seleção de documento por classificação e permite o modelo nativo de demonstração com tipo específico de manômetro. Os modelos definitivos aguardam PV-04. `certificate_review_events`, arquivos candidatos e finais, publicação oficial e histórico de prazos confirmados continuam nas respectivas tarefas.

### DEV-020 — Conferência e aprovação técnica

- `ReviewCertificate` encaminha o rascunho, registra conferência, devolução, aprovação e reabertura. O renderizador gera os bytes do candidato fora da transação. `PrivateFiles` persiste o arquivo em chave privada, revalida o fingerprint sob bloqueio do tenant e da revisão, e grava vínculo, evento de envio e transição no mesmo commit. Falha limpa o objeto próprio que ficou sem referência. O candidato fica associado ao pacote canônico submetido.
- `CertificateReviewReadiness` verifica correspondência da ocorrência e completude do modelo provisório, além dos campos obrigatórios do schema de equipamento gravado no snapshot. As especificações podem ser complementadas no cadastro e atualizadas deliberadamente no rascunho da versão aplicável. A validação de conferência e aprovação reexecuta os critérios sem cálculos metrológicos.
- A aprovação verifica o candidato persistido, seu hash, a conferência referente a esse mesmo arquivo, a permissão de aprovação e a autorização técnica corrente retornada pelo resolver da DEV-004. Datas, serviço, classificação, vínculo e revogação são avaliados no contexto da empresa. A autorização aplicada fica registrada no evento.
- O conteúdo fica em leitura durante conferência e após aprovação. A reabertura para correção exige motivo quando aprovado, grava a invalidação e mantém os eventos e PDFs candidatos anteriores privados. As alterações concorrentes usam fingerprint de estado e conteúdo.
- Os critérios de preenchimento e a conferência explícita desta fatia destinam-se à demonstração enquanto PV-03/PV-04 estão abertos. O candidato de demonstração tem marcação de rascunho e não possui numeração ou QR oficial. A DEV-021 deverá preparar o pacote final de identificação e QR antes do aceite válido de publicação; qualquer alteração dos bytes ou conteúdo exige novo aceite conforme ADR-05. A aprovação de demonstração não autoriza uso real.

### DEV-021 — Geração e publicação segura

- `PrepareCertificateIdentification` reserva e atribui número sob lock do tenant e da sequência, com chave persistente por certificado. Congela token, URL de verificação e versão 2 do modelo antes da renderização de candidato. A identidade permanece estável em nova tentativa de renderização. A aprovação anterior de candidato sem identificação precisa ser invalidada e refeita, preservando os respectivos eventos e arquivos.
- `PublishCertificateRevision` registra a solicitação e despacha `PublishCertificate` após commit, na fila `certificates`, com contexto explícito de tenant e ator. A Action verifica autorização de publicação, aprovação do conteúdo e bytes exatos, escopo técnico registrado ainda vigente, data de emissão e divergências impeditivas aplicáveis ao item ou à OS.
- O job relê o candidato privado pelo serviço de arquivos, verifica a integridade e grava uma cópia final privada com os mesmos bytes. A transação registra estado publicado, ponteiro documental, evento, SHA-256, prazo confirmado e solicitação concluída conjuntamente. Solicitações repetidas durante o intervalo de processamento reutilizam a solicitação existente; após publicação retornam o registro concluído. Solicitações interrompidas podem ser retomadas após o intervalo de recuperação da fila, com chave nova. Chaves antigas são ignoradas. Falhas recuperáveis mantêm a revisão aprovada e possibilitam nova tentativa.
- O download exige policy e contexto do tenant; os snapshots e hashes preservados orientam a consulta do arquivo final. O QR possui endereço estável reservado e responde com indisponibilidade até DEV-022. A versão do certificado, a autorização e a numeração usadas em homologação são fictícias. G02/G03/G04 continuam pendentes para uso real.

### DEV-022 — Verificação pública de demonstração

- `PublicCertificateVerification` é uma consulta de leitura dedicada, com seleção explícita dos campos públicos e junções compostas da revisão, certificado, número e tenant. A busca usa apenas UUIDv4 da revisão; os global scopes das entidades operacionais permanecem em vigor. O emissor vem do snapshot publicado. A consulta exige revisão publicada indicada pelo ponteiro vigente, número atribuído e tenant ativo de demonstração, com ambiente local ou de testes e preview habilitado.
- O controller público retorna 200 com projeção mínima, 404 uniforme para token desconhecido/reservado ou registro indisponível e 503 genérico para falha de consulta. Limite de 30 solicitações por minuto por IP, inclusive entre tokens diferentes, com retorno 429 e Retry-After. Respostas possuem `Cache-Control: no-store`, `X-Robots-Tag: noindex, nofollow, noarchive` e `Referrer-Policy: no-referrer`. A rota de leitura não exige sessão ou cookies. Downloads privados exigem autenticação e policy.
- A próxima intervenção não participa da determinação de autenticidade. Revisões substituídas e canceladas serão integradas nas DEV-034/035. PV-06/G05 permanece aberto para a política real de exposição e tenants inativos.

### DEV-023 — Conta e portal inicial

- `ManageCustomerPortal`, sob `CustomerPolicy::managePortal` e `AuthorizationTransaction`, cria convite de 256 bits (hash persistido), expiração de 30 minutos e uso único. A entrega local de demonstração é manual por link com token no fragmento, evitando transmissão do token em requisição GET. `ClaimCustomerPortalInvite` valida tenant/cliente ativos, estado/validade do convite, concessão vigente do emissor e credencial do destinatário. Aceite transacional cria ou reativa vínculo, preservando a senha de identidade existente. A recuperação de senha global requer entrega segura de e-mail e procedimento próprio.
- O guard `portal` usa o mesmo provedor de identidades ativas, com autenticação e seleção de vínculo independentes do guard `web`. `PortalAccess` resolve tenant, ator, cliente e versão do vínculo por consulta explícita de identidade. Sem criar `TenantMembership`, a conta externa não adquire permissões internas. Login, aceite de convite e download têm limites de frequência independentes. A sessão rotaciona no login e na troca de contexto; o vínculo e sua versão são revalidados em cada requisição. A desativação incrementa versão e bloqueia o acesso subsequente mesmo em sessão anteriormente autenticada.
- `PortalCertificates` é a fronteira de leitura do portal: junções compostas e filtro obrigatório por tenant/cliente do vínculo, ponteiro de revisão vigente, estado publicado e arquivo final pronto com SHA-256 correspondente. `PrivateFileContents` reutiliza a verificação dos bytes privados com o leitor interno. Após leitura, nova verificação do vínculo e arquivo sob lock do tenant precede o registro auditável e a entrega. A rota interna de arquivos conserva sua própria policy.
- A experiência inicial é Blade responsivo, com login, ativação, seleção de cliente e lista paginada de certificados; a documentação técnica, rascunhos, anexos internos e histórico não integram esta lista. Somente contextos de demonstração local habilitados são acessíveis até PV-06/07/08/G05.

### DEV-024 — Jornada integrada

A validação local reutilizou Actions, Policies e migrations das DEV-014–023. O navegador gravou a OS direta, custódia, execução, especificações, conteúdo, conferência e aprovação e solicitou a publicação pela fila Redis. O arquivo candidato, final e download do portal apresentaram o mesmo SHA-256; a previsão de intervenção foi confirmada pelo documento publicado. A projeção de certificados na central da OS usa carregamento antecipado de revisão e número para perfis autorizados, mantendo a policy na consulta de cada certificado. A apresentação do planejamento separa o endereço do cliente do local de execução laboratorial. Não foi necessária migration ou alteração de stack.

### DEV-025 — Comparação planejado × executado

- `PlannedItemProgress` calcula cobertura da linha liberada, usando serviço, equipamento e tipo do snapshot da ocorrência. A seleção de vínculos em `RecordExecutionItem` utiliza a mesma regra sob os locks existentes. Para equipamentos, as ocorrências correspondentes são agrupadas por ativo; para serviços sem ativo, pela origem da repetição. Uma repetição preserva a maior quantidade correspondente do grupo e não duplica a cobertura. Quantidades são calculadas com BCMath na escala 3.
- Ocorrências pendentes, em andamento ou realizadas consomem capacidade de vinculação. Apenas as realizadas reduzem o saldo a executar. Uma ocorrência anterior realizada mantém sua cobertura quando uma tentativa posterior falha. O indicador de identificação considera equipamentos com ocorrência correspondente em situação diferente de não realizado. A ausência explícita e a interrupção permanecem no histórico; o saldo em aberto não gera falta definitiva automaticamente.
- Novas diferenças gravam motivo, autoria e instante, com evento `execution_discrepancy.detected`. Excedente armazena a previsão e quantidade correspondente vinculada no instante da detecção. A comparação consulta a revisão liberada, sem mutá-la, e apresenta previsão e fatos reais lado a lado, com paginação e atalho para a ocorrência autorizada. Conciliação e destinação de diferenças seguem DEV-026. A migration incremental 000031 amplia a precisão de `actual_quantity` para comportar totais acumulados, com proteção contra redução de capacidade quando existirem valores maiores.

### DEV-026 — Conciliação e evidências

- `ReconcileDiscrepancy` exige `WorkOrderPolicy::reconcile` (`work_orders.reconcile`, OS liberada em andamento e contexto de demonstração). Autorizações externas e eventos da decisão são append-only. A Action utiliza `AuthorizationTransaction`, lock da OS/divergência e chave de versão do último evento, revalidando permissão e pertencimento dos itens. Escopo explícito por ocorrência ou toda a OS. A avaliação preserva a ocorrência original, decisões anteriores e snapshot da revisão liberada.
- Conforme a atualização 8c9c848, impacto e requisitos de novo aceite comercial e revisão operacional são independentes. Aceitar exige autorização afirmativa documentada e ausência de revisão operacional necessária. Ciência ou recusa permanecem registráveis em avaliação. Para adicional já executado, a anterioridade da autorização deve ser demonstrável no fluxo de demonstração. Se uma autorização afirmativa foi registrada anteriormente para o mesmo alcance e condição comercial, o responsável pode confirmá-la na resolução, preservando a data e o registro original. Revisão necessária mantém pendência aberta; resolução de não publicação mantém o bloqueio. As decisões não aprovam resultados técnicos.
- O propósito privado `discrepancy_evidence` reutiliza validação e gravação transacional de evidências da OS. `StoredFilePolicy` valida vínculo à divergência e acesso à OS. A projeção de bloqueio e a lista de ocorrências afetadas são atualizadas na mesma transação do evento. `PublishCertificateRevision` verifica origem, alcance global e ocorrências afetadas tanto na solicitação quanto na efetivação. Não há alteração de documentos publicados.
- A DEV-026 registra encaminhamentos e relações manuais à revisão histórica. A DEV-027 implementará a revisão liberada correspondente; a DEV-028 tratará as destinações e encerramento. Proposta obrigatória configurável, com exigência inicial na SEND, criação idempotente de uma OS por proposta e vínculos das revisões comerciais/operacionais permanecem no planejamento DEV-029–031. A regra real de autorização de campo segue PV-01/G03.

### DEV-027 — Revisão da OS e histórico

- `ManageWorkOrderRevisions` cria rascunhos de revisões liberadas, edita o planejamento com `ResolvePlanning` e `SavePlanningItems`, vincula divergências e abandona com justificativa. O `WorkOrderPolicy` distingue `work_orders.revise` para criação/edição/abandono, `work_orders.release` para liberação e `work_orders.reconcile` para vincular e resolver divergências. O identificador UUID de submissão e token de conferência evitam duplicidade e edição concorrente; o hash inclui conteúdo, motivo, snapshot de conferência e últimas decisões relacionadas.
- `ReleaseWorkOrderRevision` volta a validar o planejamento, revisões e autorizações sob lock de tenant e OS, verifica correspondência exata ao snapshot conferido, cria autorização de liberação e o snapshot final, atualiza estados e ponteiro na mesma transação. Não usa o alocador de numeração documental. O número da OS e seu estado operacional são preservados. A revisão substituída permanece intocada quanto ao conteúdo. A guarda do modelo e o builder restringem edição e exclusão do histórico.
- `RevisionCoverage` associa ocorrências anteriores à nova revisão por linhagem persistida, correspondência explícita de divergência e instrumento/serviço específico inequivocamente identificado. A UQ impede dupla associação na mesma revisão. `PlannedItemProgress` utiliza a união da origem na revisão vigente e dos vínculos transportados, preservando repetições e fatos reais. Novas ocorrências apontam para a vigente; repetições usam a correspondência histórica na vigente quando existente.
- `ResolveRevisionDiscrepancies` verifica a alteração e a autorização afirmativa de cada divergência vinculada. Para adicional já realizado, exige comprovação de autorização prévia conforme o procedimento de demonstração DEV-026. Requisitos técnicos, comerciais e revisão são independentes. Impactos globais ou ambiguidades não comprovadas permanecem em avaliação para decisão autorizada. Se o aceite necessário for obtido depois da liberação, a conciliação explícita pode fundamentar a resolução na revisão vigente relacionada quando comprovadamente compatível. Enquanto houver rascunho vinculado, o impedimento não pode ser removido pela mera alteração da decisão; o vínculo deve ser tratado primeiro.
- A página dedicada de revisão utiliza o formulário de planejamento existente e apresenta comparação por linhagem a partir dos snapshots. A aba Revisões consulta justificativas, autorias, liberações, vínculos e histórico. A aprovação operacional ocorre na confirmação da liberação, com registro da autorização e da versão conferida. A destinação de saldos, encerramento da OS, módulo comercial e demais mudanças de certificados seguem as etapas previstas.

### DEV-028 — Destinações finais e encerramento da OS

- A central da OS adiciona a aba Encerramento. `WorkOrderClosureReadiness` reúne cobertura da revisão vigente, destinações ativas, divergências históricas, situações das execuções e documentos e custódia registrada. A cobertura realizada reutiliza `PlannedItemProgress` e é registrada no snapshot do evento de encerramento. Destinações excepcionais são eventos append-only, com autorização externa de escopo final e reversões justificadas.
- `RecordFinalDisposition` exige `work_orders.reconcile` e valida a revisão vigente, saldo decimal e a autorização sob lock transacional. Substituição contabiliza uma ocorrência individual compatível, conciliada e ainda sem cobertura. Destinações de linhagem são herdadas quando o escopo permanece compatível; alterações de escopo exigem nova avaliação. Disposição de documento impede sua publicação, inclusive em solicitação enfileirada. O histórico conserva eventos anteriores.
- `CompleteWorkOrder` exige `work_orders.close`, revalida os controles sob `AuthorizationTransaction` e registra o estado Concluída, instante, membro responsável, justificativa e snapshot da cobertura/documentos. As policies impedem novas execuções, revisões, destinações e custódia após conclusão. A consulta histórica permanece disponível. Serviço exclusivamente em campo sem custódia registrada pode ser encerrado. O procedimento real de exceções, custódia aplicável e retomada depende de PV-02/G03.


### DEV-046–050 — instalações e localização

Catálogo e movimentações seguem AuthorizationTransaction, contexto explícito e FKs compostas. As permissões location_catalog.manage e sectors.create separam administração de catálogo e cadastro rápido. A migração disponibiliza as permissões aos papéis que já possuem company.manage, preservando as demais concessões. Inativação preserva vínculos e continuidade; novas associações a tipos ou setores inativos são recusadas. A edição do ativo e a ação em massa compartilham a resolução de setores e o registro transacional de movimentações; as mudanças cadastrais são independentes da custódia. O planejamento mantém origem explícita do local e snapshots liberados. Divergência identificável de local efetivo é tratada individualmente pela conciliação existente, preservando PV-01.

Os dados históricos de localização do equipamento vêm da ocorrência de execução. Correção controlada no rascunho recalcula o hash e é auditada. O renderizador de demonstração é versionado, com v3 para prévia e v4 para numeração/QR. Os modelos de referência disponibilizados no Google Drive da SEND, inclusive nas planilhas de calibração, devem orientar o desenvolvimento acreditado e não acreditado. PV-04/G04 mantêm validações e homologações para uso oficial; o desenvolvimento dos modelos pode prosseguir.

### Localização de equipamentos na proposta — 19/12/2026

`MoveProposalAsset` revalida o contexto comercial, a origem da solicitação quando aplicável, o cliente, o serviço e a permissão de edição do equipamento dentro de `AuthorizationTransaction`. O painel usa os campos de `AssetResource` e delega a movimentação individual a `SaveAsset::move`. A versão conferida ao abrir o painel impede substituir uma movimentação concorrente.

`ResolveProposalDraft` obtém a unidade e a versão de localização do equipamento sob bloqueio. A conferência ocorre antes da prévia e nas duas verificações da emissão, antes e depois de renderizar. `ProposalSnapshot` fornece a mesma projeção à consulta e ao modelo PDF v2. `ProposalOperationalPlan` lê a unidade congelada. Snapshots sem `location_source` conservam a regra anterior de herança. `ResolvePlanning` preserva a ausência explícita apenas no item comercial de origem. O local efetivo permanece sob responsabilidade da execução.

### DEV-029A — Atendimento e origem da proposta

- O recurso interno de solicitações segue a mesma restrição de demonstração local das propostas. A Policy exige vínculo ativo e `customer_requests.view`. Para registrar, editar rascunhos, anexar, encaminhar e cancelar, exige também `customer_requests.manage`. Para gerar proposta, exige `customer_requests.convert` e autorização de criação pela `ProposalPolicy`. Os papéis padrão novos separam Atendimento e Comercial. Papéis já configurados conservam as concessões existentes.
- `ManageCustomerRequests` valida os dados na empresa ativa, compara a versão do rascunho, revalida no encaminhamento e registra alterações com `ActivityRecorder`. O serviço é consultado por ID e nome no atendimento. O formulário não incorpora o cadastro rápido de serviços com preços. `PrivateFiles` valida tipo, tamanho e conteúdo, grava em chave privada e confirma o vínculo com o rascunho sob bloqueio. O download verifica novamente o acesso à solicitação.
- `ConvertCustomerRequest::prepare` monta a cópia editável exclusivamente após autorização comercial. O identificador da origem fica protegido por `Locked` no Livewire. Ao salvar, `execute` usa `AuthorizationTransaction`, bloqueia e revalida a solicitação, mantém o cliente e chama `SaveProposalDraft` com chave de criação própria. `ResolveProposalDraft` continua validando os itens e valores. Vínculo, mudança de situação e auditoria participam do mesmo commit. A criação direta continua independente. A análise crítica é externa e o aceite da DEV-031 permanece separado.

### DEV-029A.1 — Instruções técnicas da revisão aprovada

- A conversão monta uma cópia editável da faixa, TAG, pontos, local e observações do item. `ProposalItem::FIELDS` mantém `technical_instructions` em propostas diretas, cópias e snapshots. A versão `pdf.proposal-v2` identifica instruções e observações comerciais para o cliente nos dois modelos. Reutiliza o layout imutável da v1 e inclui ambos os arquivos no checksum. Os arquivos históricos conservam seus checksums.
- `ProposalOperationalPlan` projeta os dados operacionais da revisão aprovada. O hash omite a nova chave quando vazia para manter a comparação com aceites antigos. A comparação por item inclui o texto técnico. Alterações exclusivamente financeiras ou em observações comerciais não exigem nova revisão operacional.
- `ApplyCommercialAcceptance` preserva observações manuais ao reconhecer a linha pela identidade operacional e, em repetições, pela numeração do item na proposta. Se uma observação ficaria sem correspondência, a aplicação é revertida e o aceite permanece pendente de conferência. O bloqueio de liberação e as permissões vigentes continuam aplicáveis.
- `ResolvePlanning` ignora instruções enviadas pelo formulário de OS. A liberação lê o valor persistido. `ServiceExecutionItemPage` consulta o snapshot da linha na revisão liberada da OS ou o vínculo histórico da execução existente. A tela não carrega a proposta.

### DEV-029A.2 — Campos do equipamento na solicitação

- A versão do tipo define os dados do primeiro contato. `AssetTypeVersion::requestFields()` reúne os atributos básicos selecionados e os campos técnicos visíveis em ordem. A obrigatoriedade da conferência continua no schema integral. O atendimento usa `SpecificationValidator::values` com preenchimento parcial.
- A seleção de equipamento exige cliente compatível e empresa ativa. A busca é limitada e os rótulos selecionados são consultados em lote. `RequestEquipment` sugere valores pela chave estável, tipo e unidade e os valida contra os limites e opções vigentes. A edição de um rascunho lê os valores salvos, inclusive respostas omitidas.
- `ManageCustomerRequests` resolve e valida as linhas sob a transação de autorização. Compara a versão da solicitação e a versão técnica aplicável. A gravação usa o ID do item vinculado à solicitação e o cast do modelo também na inclusão em lote. As versões preservadas permitem ler valores antigos após mudanças na configuração. O formulário verifica também as chaves brutas do Livewire antes da gravação.
- A conversão associa cada linha à origem validada na solicitação bloqueada. A revisão copia esse vínculo interno fora dos dados contratuais. A OS continua referenciando o item da proposta e a execução consulta as instruções aprovadas conforme DEV-029A.1. A consulta ao pedido original passa pela autorização de solicitações.

### DEV-029 — Propostas e itens comerciais

- `SaveProposalDraft` grava identidade da proposta, revisão 00 e itens numa transação autorizada. `ResolveProposalDraft` valida cliente, contato, locais, serviço, tipo/ativo, modalidade e preços sob contexto da empresa. `ProposalTotals` centraliza o cálculo monetário decimal, com arredondamento por linha de metade para cima, desconto absoluto por item e totais do documento calculados a partir das linhas. A prévia interativa utiliza o mesmo cálculo.
- `ProposalPolicy` exige `proposals.manage` no contexto autorizado de demonstração. As referências usam FKs compostas. A edição preserva a identidade das linhas mantidas, valida fingerprint do rascunho e registra auditoria. Chave de criação evita duplicação por reenvio. A numeração e o ponteiro da revisão comercial corrente serão atribuídos na formalização na DEV-030; decisões e integração com a OS seguem DEV-031.

### Proposta única — decisão de 19/12/2026

- RF-05 e RN-PRO-001/004 usam `ProposalModelType::forResponsibilities` no editor, na resolução do rascunho e na conferência do tipo salvo. A prévia e a emissão verificam a divergência sob bloqueio antes de renderizar ou reservar número. A cópia parte dos termos congelados. Os templates e PDFs históricos mantêm a apresentação original.
- RN-PRO-005/009 e RN-OS-006/007 vinculam o texto visível ao template e aos termos congelados do aceite aplicado. `ProposalOperationalPlan` projeta apenas as responsabilidades impressas. Na liberação vale o aceite da autorização. Revisões operacionais manuais herdam o acordo da base liberada. O servidor compara os planos das duas revisões comerciais sob a mesma regra, inclusive para aceites antigos cujo hash ignorava as responsabilidades. Preservar os hashes históricos e restringir os dados financeiros ao comercial.

### DEV-030 — Formalização e revisões comerciais

- `IssueProposalRevision` valida o rascunho e seus totais sob lock do tenant, reserva o número da proposta por identificação idempotente e captura o conteúdo com `ProposalSnapshot`. A numeração de proposta utiliza a sequência comercial aprovada. Uma falha do renderizador conserva a reserva para nova tentativa. A prévia usa o modelo de rascunho sem alocação de número.
- Os modelos Blade v1 comercial e técnico-comercial são uma allowlist versionada, com checksum do renderizador e dados congelados de emissor, logo, cliente, contato, itens e termos. O renderizador existente gera o PDF fora da transação. A gravação privada revalida a versão e o snapshot, congela a revisão e seus itens, atribui o número e atualiza o ponteiro comercial numa única transação. Alteração durante a geração rejeita a formalização e elimina somente o arquivo temporário sem vínculo.
- `CreateProposalRevision` exige justificativa, utiliza a revisão formalizada como base e copia as condições da proposta em novo rascunho. Constraint por proposta garante uma revisão editável de cada vez. O número permanece o mesmo. Histórico e PDF das revisões anteriores são consultáveis por usuários com autorização comercial. A finalidade `proposal_pdf` exige cliente, arquivo PDF e verificação do vínculo da revisão para o acesso privado. O PDF formalizado é lido pelos bytes persistidos, com SHA-256 verificado. O aceite e a conversão permanecem na DEV-031.


### DEV-031 — Decisão comercial e integração ao planejamento

- `RecordProposalDecision` exige `proposals.record_decision`, revisão corrente formalizada, snapshot e PDF íntegros. A decisão append-only registra data real na zona da empresa, responsável externo, responsável interno, método e referência ou evidência privada. O reenvio idêntico retorna a decisão existente. A validade é calculada na zona da empresa. Em homologação, o aceite e seu registro devem ocorrer dentro da validade (PV-10).
- `StartReceiptRequest` inicia uma solicitação vinculada sem alterar a proposta direta nem registrar conversão. Exige gestão da proposta e criação de solicitação. `LinkProposalDraft` só está disponível quando a política admite OS direta. Exige permissão comercial e de gestão da OS e valida mesmo cliente, rascunho e ausência de vínculo concorrente. `CreateWorkOrderFromProposal` cria ou adota a OS na transação da decisão, mantendo sua identidade e recebimentos. `ProposalOperationalPlan` extrai o escopo e os itens sem valores comerciais. O prazo comercial fica disponível para orientar o planejamento operacional.
- Aceites e aplicações preservam vínculos por revisão comercial e operacional. `ApplyCommercialAcceptance` reutiliza o fluxo de elaboração de revisão existente. Alteração somente comercial mantém o planejamento; alterações operacionais aguardam aplicação quando falta autorização ou existe rascunho concorrente. A liberação explícita usa a autorização comercial registrada quando aplicável. `CommercialReleaseGuard` verifica vínculo e conformidade do planejamento. A configuração `requires_approved_proposal` impede criação direta e vínculo manual desde o rascunho. A gestão da OS aceita e as revisões mantêm autorizações independentes.

### DEV-032 — Modelos de manômetro baseados nas referências SEND

- `PressureGaugeTemplate` seleciona o modelo pela classificação efetiva da execução e pelo documento esperado configurado no serviço. Manômetro não acreditado usa versões 5 (prévia) e 6 (numeração/QR); manômetro acreditado usa versões 1 e 2. Os quatro registros têm schema e checksum do renderer `pdf.pressure-gauge-reference-v1`, separado dos renderers históricos. A definição do modelo e a classificação são vinculadas por FK composta, e a aprovação continua exigindo autorização técnica vigente para o serviço e a classificação.
- A referência em PDF e as planilhas SEND orientam identificação, instrumentos padrão, rastreabilidade, procedimento, condições de calibração, tabela de leitura em SI e unidades informadas, características metrológicas e observações. Valores decimais são armazenados como texto, sem avaliação de fórmulas ou conversões. O prazo permanece opcional. Os rascunhos e candidatos de demonstração apresentam marcação explícita, sem declaração ou marca oficial de acreditação. G04 segue aplicável ao uso oficial.

### DEV-033 — PDF elaborado externamente

`CertificateDraftEligibility` seleciona a configuração de documento por classificação, inclusive PDF importado. `PrepareCertificateIdentification` prepara número e token mesmo antes de existir o arquivo; endpoint privado `certificates.draft-qr` fornece PNG do token da revisão exata. `ImportCertificatePdf` valida estrutura e tamanho, registra o original privado e sua confirmação de identidade, preserva o histórico e vincula SHA-256 e hash dos metadados. Arquivos estruturalmente legíveis incompatíveis com a importação estática aguardam tratamento. A conferência manual verifica dados, QR e número; o envio e a publicação copiam os bytes exatos e verificam sua integridade. Os laudos individuais utilizam a sequência própria e o mesmo controle de autorização. O procedimento oficial de assinatura/importação permanece em PV-05/G04.

### DEV-034 — Revisão documental e substituição atômica

`CreateCertificateRevision` valida `certificates.revise`, referência à vigente e justificativa. Copia dados congelados para nova revisão, sem herdar o aceite, número de revisão pública ou arquivo anterior. A sequência documental mantém o mesmo número e a nova versão recebe token próprio. `PublishCertificateRevision` exige base ainda vigente, substitui a revisão-base e registra evento e ponteiro da nova na mesma transação. Uma revisão em andamento por certificado e uma vigente são garantidas por constraints. Consultas privadas permitem acessar a revisão histórica exata; a projeção pública do QR expõe situação substituída com metadados mínimos; portal e prazos seguem o ponteiro vigente.

### DEV-035 — Cancelamento documental

`CancelCertificateRevision` exige autorização `certificates.cancel` e motivo. A mudança de status e a limpeza condicional do ponteiro de revisão vigente ocorrem na mesma transação, com evento append-only. O arquivo histórico continua privado e íntegro. A consulta pública informa cancelamento da revisão exata; o portal e o prazo corrente deixam de considerá-la vigente. Uma nova versão pode seguir seu próprio fluxo técnico após cancelamento da base, sem reativação automática.

DEV-036/037 (19/12/2026): portal com projeções explicitamente limitadas ao vínculo cliente/tenant, detalhes históricos sem download e prazos atuais por ocorrência. ZIP pequeno síncrono limitado a 15 itens e 20 MiB, com manifesto privado, revalidação na entrega, expiração de 10 minutos e limpeza agendada (`portal:expire-downloads`). O histórico é preservado na trilha de auditoria.

DEV-038/039: a cronologia compartilhada calcula a situação atual por ocorrência efetiva, com filtros por serviço e data em lotes de equipamentos. Indicadores usam as queries e permissões das listagens. A tela de auditoria projeta somente metadados autorizados e alterações de estado selecionadas, sem disponibilizar os payloads brutos.

DEV-040–042: painel de equipe, convite interno local com token opaco, perfis e troca autenticada de senha reaproveitam RBAC e identidades. As listas empresariais reautorizam mount/hydrate; durante a renderização, um snapshot de leitura das permissões vigentes evita consultas por linha. O snapshot é limpo ao final da renderização e pelo middleware; mutações e downloads fazem verificações atuais. Relatórios de desempenho, restauração isolada e pendências do staging externo em `evidencias/DEV-042/README.md`.

A fila de aprovação em APP-01 utiliza a mesma definição de vigência e restrições de escopo do `TechnicalAuthorizationResolver`, correlacionada ao serviço executado e à classificação exata da revisão. A autorização da ação técnica continua independente e revalidada no procedimento de aprovação.
