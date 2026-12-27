**DEV-INT-01 · PRD v1.0 · 20/12/2026 · Configurações → Comunicações → Integrações**

**Operação empresarial · 24/12/2026.** SMTP ativo e verificado atende a equipe, o portal e propostas. O Chait ativo e verificado atende propostas e avisos de certificados. O domínio autorizado, a resolução de destinos públicos e as permissões continuam obrigatórios.

[Módulos](../README.md) · [Estado atual](../../planejamento/estado-atual.md) · [Evidências locais](../../evidencias/DEV-INT-01/README.md) · [Pendências](../../planejamento/pendencias.md)

**Situação em 23/12/2026.** A configuração e os testes manuais por empresa têm [implementação local](../../evidencias/DEV-INT-01/README.md). As restrições de escopo deste PRD se aplicam ao teste dos canais. O [envio comercial](DEV-INT-02-envio-de-propostas.md) é uma entrega posterior, com permissões próprias. A homologação dos provedores permanece [pendente](../../planejamento/pendencias.md).

Cada empresa prestadora poderá configurar e testar **uma conta SMTP e um webhook externo do Chait**. Os dois canais são independentes. O SEND continua operando normalmente com apenas um canal configurado ou com ambos ausentes.

**Limite desta entrega.** As únicas comunicações externas do novo módulo são o e-mail de teste e a requisição de teste ao Chait. Cada tentativa exige ação explícita do administrador. Salvar, habilitar ou navegar pela página nunca envia mensagens.

# 1. Resultado esperado e limites

O administrador abre **Configurações → Comunicações → Integrações**, cadastra um canal e testa a conexão. Ao retornar, vê o resultado do último teste da configuração vigente. Pode corrigir uma falha, substituir a credencial ou desativar o canal sem pedir alteração de código.

| Canal | O que a empresa fornece | O que o teste comprova |
| - | - | - |
| E-mail · SMTP | Conexão, autenticação e remetente | O servidor aceitou a mensagem de teste. A chegada à caixa de entrada depende do provedor. |
| WhatsApp · Chait | URL exclusiva de um webhook externo do seu workspace | O Chait confirmou a captura da amostra em modo Teste. Entrega de WhatsApp e execução de fluxos ficam fora da verificação. |

**Decisão de produto.** A configuração pertence à empresa prestadora e vale para o seu ambiente. O SMTP administrativo da plataforma permanece separado.

**Convenções propostas para a implementação.** Reutilizar a permissão de gestão da empresa, pedir um destinatário a cada teste de e-mail, exigir novo teste após mudanças e limitar o Chait aos domínios autorizados na implantação.

## Fora do escopo

- Definir momentos de envio, eventos comerciais, agendamentos, destinatários comerciais, telefone de WhatsApp, preferências ou combinações entre canais.

- Enviar documentos ou links de negócio. Alterar solicitações, recebimentos, propostas, aceites, OS, certificados, vencimentos, convites ou portal.

- Criar modelos de mensagens comerciais, central de notificações, filas de disparos, retentativas automáticas ou histórico de entregas a clientes.

- Configurar números, QR Code, contatos, tags, regras, fluxos ou provedores dentro do SEND. O Chait administra esses recursos. Nenhum endpoint de entrada será criado no SEND.

Mantém-se o adiamento de WhatsApp automático e avisos previsto na seção 9 do [PRD_1.md](../../produto/PRD_1.md). O teste usa os mesmos quatro campos do [envio manual de propostas](DEV-INT-02-envio-de-propostas.md#rf-com-08--whatsapp-por-webhook-externo-do-chait), sempre com dados fictícios.

# 2. Experiência do administrador

## RF-INT-01 · Acesso e visão geral

A aba **Integrações** de **Comunicações** mantém o endereço `/app/{tenant}/settings/integrations`. Exigir conta, empresa e vínculo ativos e a permissão `company.manage`. O administrador global do SaaS só acessa essa área com vínculo empresarial autorizado. Um perfil de cliente, técnico ou comercial por si só não concede acesso.

Para quem administra a empresa, [os avisos de Configurações](../../evidencias/Avisos-configuracoes/README.md) indicam ausência de canal habilitado, teste pendente ou falha. O aviso usa os estados da tabela abaixo e é independente da fila de envios. Um canal habilitado e verificado basta quando o outro está ausente ou desativado. A empresa pode continuar operando sem integrar canais.

Apresentar duas linhas fixas, adaptadas a cartões em telas pequenas. Mostrar canal, situação por extenso, data e hora do último teste da versão vigente no fuso da empresa e ações disponíveis. No SMTP, mostrar o remetente. No Chait, indicar apenas “Webhook cadastrado” ou “Webhook ausente”. Abrir a página não cria registros. A seção **Fila de envios** informa se o processador consultou a fila no último minuto, mostra as contagens de pendências e envios em processamento da empresa ativa e destaca envios sem atualização há mais de dois minutos. Não mostrar dados de destinatários nem oferecer reenvio nessa seção.

| Situação | Quando aparece | Ações disponíveis |
| - | - | - |
| Não configurado | Nenhum registro salvo | Configurar |
| Desativado | Cadastro salvo e desligado | Editar, habilitar |
| Pendente de teste | Habilitado, sem resultado da versão atual | Testar, editar, desativar |
| Teste concluído | Último teste da versão atual confirmado | Testar novamente, editar, desativar |
| Falha no teste | Última tentativa falhou ou ficou inconclusiva | Ver orientação, testar novamente, editar, desativar |

Abrir o formulário em painel lateral. No primeiro cadastro, deixar “Habilitar integração” marcado e avisar “Você poderá testar depois de salvar. Nenhuma mensagem automática será enviada.” Permitir desmarcar para salvar o cadastro completo como desativado. Após a criação, usar ações próprias para habilitar ou desativar. Fechar o painel após sucesso e atualizar o resumo.

Aplicar os padrões homologados do Filament. Mostrar validação junto ao campo, indicador de processamento e bloqueio de clique duplo. Confirmar desativação em modal curto, preservando a credencial. Alertar uma única vez ao descartar alterações, inclusive quando só o segredo foi digitado. Sucesso dura quatro segundos. Erros persistem até dispensa, com orientação de correção.

## RF-INT-02 · Configurar e-mail

| Campo | Regra no servidor |
| - | - |
| Servidor SMTP | Nome DNS completo com até 253 caracteres. Normalizar caixa e espaços externos. Recusar IP literal, URL, caminho ou porta embutida. |
| Porta | Inteiro de 1 a 65535. Sugerir 587 com STARTTLS e 465 com TLS implícito. Preservar porta personalizada válida. |
| Segurança da conexão | STARTTLS obrigatório ou TLS implícito. Abortar em caso de falha na proteção da conexão. |
| Usuário SMTP | Obrigatório, até 255 caracteres. |
| Senha SMTP | Obrigatória na criação. Até 1.024 caracteres. Preservar os caracteres exatos. |
| E-mail do remetente | Um endereço válido, até 255 caracteres. |
| Nome do remetente | Obrigatório, até 255 caracteres. Rejeitar quebras de linha em campos de cabeçalho. |

O remetente pertence à integração. Alterá-lo preserva os dados cadastrais e documentais da empresa. Na edição, abrir o campo vazio. Se houver senha salva e legível, mostrar o selo verde **Senha cadastrada** com ícone de confirmação junto ao rótulo e orientar a deixar o campo em branco para mantê-la. Ocultar o selo durante a digitação da substituta. A indicação de cadastro independe do resultado do teste SMTP. Exigir nova senha ao trocar servidor, porta, segurança ou usuário. Isso impede o envio da senha anterior a um novo destino.

## RF-INT-03 · Configurar WhatsApp via Chait

Solicitar somente a **URL do webhook externo** criada no workspace da empresa no Chait. A URL inteira é secreta. Na edição, aceitar campo vazio para manter e novo valor para substituir. Não exibir, copiar ou revelar o valor salvo. O administrador pode consultar o endereço original no Chait.

Exigir HTTPS na porta 443, implícita ou explícita, com caminho exato `/webhooks/{chave}`. A chave contém 64 caracteres hexadecimais minúsculos. Recusar credenciais embutidas, parâmetros, fragmentos, caminhos alternativos, IPs e o webhook técnico de WhatsApp. Validar o domínio conforme a seção 5.

A ação **Ver exemplo de teste** apresenta o JSON da seção 3 com a descrição dos campos. Não oferecer editor de conteúdo ou disparo livre.

# 3. Testes manuais

## RF-INT-04 · Testar e-mail

1. Ao clicar em **Testar** ou **Testar novamente**, abrir **Enviar e-mail de teste** com o campo **E-mail do destinatário** vazio e obrigatório. O operador informa um único endereço e confirma o envio. Validar o endereço no servidor antes de consumir uma tentativa ou abrir conexão. Recusar listas, quebras de linha e alterações do assunto ou corpo. Exibir o erro junto ao campo. Usar o destinatário apenas nesta tentativa, sem gravá-lo na configuração ou na auditoria.

2. Criar uma conexão exclusiva para a operação usando o SMTP salvo da empresa ativa. Utilizar o remetente cadastrado, assunto “Teste de e-mail do SEND” e texto fixo identificando o teste e a empresa. Excluir documentos, links de acesso e dados de clientes.

3. Registrar sucesso somente quando o servidor aceitar a mensagem. Exibir “O servidor aceitou o e-mail de teste. Confira a caixa de entrada e a pasta de spam do destinatário.” Interrupção ou falha de autenticação, certificado ou conexão não gera verificação.

Preservar `config('mail.default')`, o remetente global e o serviço `AdministratorInvitationDelivery`. Nunca substituir SMTP empresarial indisponível pelo SMTP do SaaS, por outro canal ou por `log`.

## RF-INT-05 · Testar webhook

Exibir “Coloque o webhook do Chait em modo Teste. A captura pode substituir o exemplo anterior no Chait.” Pedir confirmação em **Enviar teste**. O SEND não altera o modo remoto.

Enviar um único `POST` à URL salva com `Content-Type: application/json` e `Accept: application/json`. Construir no servidor a seguinte amostra exclusiva para teste.

```json
{
  "event_id": "send-test-jqptwazbmdfc",
  "whatsapp": "telefone-ficticio",
  "nome": "Contato de teste",
  "mensagem": "Olá! Esta é uma mensagem de teste do SEND."
}
```

O prefixo `send-test-` identifica a amostra. Gerar um `event_id` distinto por tentativa com doze letras minúsculas aleatórias após o prefixo. Os campos `whatsapp`, `nome` e `mensagem` permitem configurar o fluxo diretamente a partir da captura. Manter a amostra inteira sem telefone válido, inclusive no identificador. Não incluir IDs internos, valores, anexos ou informações de clientes.

| Resposta | Conduta |
| - | - |
| HTTP 200, objeto JSON válido e `status` igual a `received` | Verificar. Exibir “O Chait recebeu o teste. Confira a amostra no webhook.” |
| `processed`, `ignored`, `invalid_phone` ou outra resposta inesperada | Não verificar. Orientar a conferir o modo Teste e o endereço do webhook. |
| HTTP 401, 403 ou 404 | Orientar a conferir o endereço e a disponibilidade do webhook. |
| HTTP 429 | Orientar a aguardar antes de um novo teste manual. |
| Redirecionamento, erro de rede, tempo esgotado, JSON inválido ou resposta excessiva | Encerrar sem confirmação. Orientar a conferir a conexão e testar novamente. |

Descartar o corpo após a validação. O Chait pode guardar a amostra em modo Teste. A captura não identifica para o SEND qual workspace é o proprietário da URL. Orientar o administrador a conferir o workspace de destino antes de salvar.

## RF-INT-06 · Estado e falhas

- **Salvar.** Exigir cadastro completo mesmo quando desativado. Uma alteração efetiva, inclusive de remetente, segredo ou habilitação, incrementa a versão do canal e limpa a verificação e o resultado exibido. Gravação idêntica preserva a versão e o teste. Comparar os valores normalizados antes de criptografar.

- **Habilitar e desativar.** Habilitar leva a “Pendente de teste”. Desativar conserva os dados, invalida a verificação e bloqueia novos testes. Nenhuma dessas ações executa um teste.

- **Testar.** Usar somente a configuração persistida e habilitada. Sucesso grava a verificação. Nova falha limpa a verificação anterior, registra a tentativa e preserva a credencial. Bloqueio por permissão, limite ou clique duplicado não altera o resultado.

- **Corrigir.** Na falha de validação, preservar os campos comuns e limpar o segredo digitado. Se houver erro ao decifrar a credencial gravada, permitir substituir integralmente a configuração sem expor o valor anterior.

- **Interpretar.** O canal só fica verificado localmente se estiver habilitado e o último teste da versão vigente tiver sucesso. Essa situação não autoriza um envio de negócio.

# 4. Persistência e concorrência

Criar uma migração incremental para `tenant_integrations`. Isolar as conexões do perfil cadastral e de `tenant_settings.document_defaults`. Não copiar credenciais do `.env` para o banco. Empresas existentes começam com os canais ausentes.

| Coluna | Tipo e regra |
| - | - |
| `id`, `tenant_id` | Chave primária e FK para `tenants.id` com exclusão restrita. |
| `channel` | String curta. Restringir no banco a `smtp` ou `chait`. |
| `enabled` | Booleano, padrão falso no banco. |
| `configuration` | `TEXT` ou maior, com o objeto inteiro do canal criptografado, cast `encrypted:array` e atributo oculto. |
| `version` | Inteiro positivo, começa em 1 e aumenta a cada mudança efetiva do cadastro. |
| `last_test_at` | Data e hora UTC da última tentativa concluída da versão atual, opcional. |
| `last_test_result` | Nulo, `success` ou `failure`. |
| `last_error_code` | Código de erro controlado, opcional. Nunca guardar texto livre do provedor. |
| `verified_at` | Data e hora UTC da verificação vigente. Nula após falha, mudança ou desativação. |
| `created_at`, `updated_at` | Padrão do projeto com precisão de microssegundos. |

Exigir unicidade em `(tenant_id, channel)` e `(tenant_id, id)`. Impedir estados incoerentes no banco. Quando desligado ou sem teste, os quatro campos de resultado são nulos. No sucesso, `verified_at` coincide com `last_test_at` e o código de erro é nulo. Na falha, há data e código de erro, sem verificação. A reversão deve impedir perda de registros.

**Formato de configuração.** SMTP aceita exclusivamente `host`, `port`, `encryption` (`starttls` ou `tls`), `username`, `password`, `from_address` e `from_name`. Chait aceita apenas `webhook_url`. Proibir chaves extras. Nunca serializar o objeto completo em respostas.

## Ordem das operações

1. Ao gravar, resolver usuário e empresa no servidor, usar `AuthorizationTransaction` e revalidar a permissão. Consultar pelo canal com escopo ativo. Considerar versão 0 para criação. Recusar formulário desatualizado e pedir recarga. Salvar alteração e auditoria na mesma transação curta.

2. Para testar, obter trava atômica por empresa e canal. Conferir versão, permissão e habilitação. Em transação curta, auditar o início da tentativa e capturar a configuração em memória.

3. Executar a conexão fora da transação, sem bloqueios de banco. Liberar a trava ao terminar, inclusive em exceções. Não criar retentativas automáticas.

4. Ao concluir, revalidar acesso, canal, habilitação e versão em nova transação. Gravar resultado e auditoria atomicamente. Após alteração ou desativação concorrente, descartar o resultado antigo e orientar nova conferência. Se o acesso foi revogado, negar a operação e ocultar os dados.

5. Se o envio ocorreu mas a conclusão não foi gravada, sinalizar tentativa inconclusiva e evitar reenvio silencioso. Um registro de início isolado não comprova sucesso.

# 5. Segurança, isolamento e auditoria

| Regra | Implementação exigida |
| - | - |
| RN-INT-01 · Acesso | Usar `TenantContext`, `BelongsToTenant` e `PermissionKey::CompanyManage`. Validar no servidor ao listar, abrir, salvar, alternar e testar. Recusar empresa, chaves internas e resultados de teste fornecidos pelo cliente. Usar a versão do formulário apenas para comparação. |
| RN-INT-02 · Segredos | Usar o mecanismo de criptografia do Laravel. A senha e a URL só transitam na submissão explícita de um novo valor, via conexão protegida. Não preencher campos com segredos salvos. Evitar retenção em estado público do Livewire, HTML, snapshots, respostas de validação, sessão, cache e telemetria. Proteger parâmetros sensíveis e limpar a entrada após uso. |
| RN-INT-03 · Destino | Resolver A e AAAA antes da conexão. Recusar resultado vazio, falha de resolução ou qualquer endereço privado, local, reservado, multicast ou não global. Conectar somente ao IP validado, preservando o nome para TLS e, no HTTP, o cabeçalho Host. Impedir nova resolução não validada, redirecionamentos e desvio por proxy. |
| RN-INT-04 · Chait | Ler `CHAIT_ALLOWED_HOSTS` via configuração da aplicação. Usar lista de nomes completos separados por vírgula, normalizados e comparados exatamente, sem curingas. Se vazia, explicar que falta configurar o domínio e bloquear cadastro, habilitação e testes do Chait. Permitir desativar. Documentar no `.env.example` sem URL secreta. Usar os domínios da instalação do Chait utilizada. |
| RN-INT-05 · Transporte | Verificar certificado, nome do servidor e TLS. Exigir TLS antes da autenticação SMTP. Para o Chait, usar limite de conexão de 3 s e total HTTP de 5 s, resposta máxima de 16 KiB. Para SMTP, usar 5 s por operação. Limitar a tentativa a 20 s no total, inclusive DNS. Expirar a trava em 30 s. |
| RN-INT-06 · Abuso | Permitir até três tentativas manuais por empresa e por canal a cada 60 segundos em contador compartilhado. A quarta tentativa não abre conexão. Informar quando repetir. Isolar chaves de limite e trava entre empresas e canais. |
| RN-INT-07 · Auditoria | Usar `ActivityRecorder`, incluir `tenant_integration` nos tipos autorizados e vincular o ID do registro. Registrar criação, edição, habilitação, desativação, início e conclusão do teste. Para teste descartado, registrar motivo seguro se o acesso persistir. Preservar a permissão `audit.view`. |

**Metadados permitidos.** Empresa, ator, vínculo, horário, ação, canal, versão, nomes dos campos alterados, identificador local da tentativa, situação e código de resultado. Excluir senha, URL, chave, texto cifrado, destinatário, dados pessoais adicionais, corpo de requisição, resposta bruta e exceções que exponham o transporte. Usar mensagens locais e códigos como `auth_failed`, `tls_failed`, `destination_blocked`, `timeout`, `test_not_confirmed` e `configuration_changed`.

**Referências defensivas.** Consultar os guias da OWASP sobre [validação de destinos externos](https://cheatsheetseries.owasp.org/cheatsheets/Server_Side_Request_Forgery_Prevention_Cheat_Sheet.html) e [dados excluídos de logs](https://cheatsheetseries.owasp.org/cheatsheets/Logging_Cheat_Sheet.html#data-to-exclude).

# 6. Mapa de implementação no SEND

| Área | Trabalho previsto |
| - | - |
| Banco e modelo | Criar `TenantIntegration` com escopo empresarial, cast cifrado e validação do canal. Derivar a situação dos campos persistidos. Usar migração incremental e evitar `upsert`, bloqueado pelo `TenantBuilder`. |
| Interface | Criar `IntegrationSettings` e registrar página e navegação em `AppPanelProvider`. Usar `NumberingSettings` como referência, `DrawerDiscard` e `FormErrors` para edição, validação e descarte. Detectar alteração de segredo por um indicador local sem reter o valor na comparação de estado. |
| Regras | Concentrar gravação, alternância e teste em ações de aplicação. Compartilhar validação de destinos e separar os adaptadores SMTP e Chait. Injetar transportes e resolução DNS substituíveis nos testes. |
| Isolamento | Resolver a configuração no servidor a cada ação. Evitar conexões empresariais globais, credenciais estáticas e cache por processo. O SEND não pode depender dos repositórios locais do EduFlow ou do Chait para funcionar. |
| Integração existente | Preservar `CompanySettings`, `UpdateCompanySettings`, `AdministratorInvitationDelivery`, convites e regras comerciais. Manter os testes manuais na própria requisição com tempo limitado, sem fila de mensagens. |

## Referências de código conferidas

- **SEND.** `AGENTS.md`, `docs/produto/PRD_1.md` (seção 9), `docs/produto/BRD_2.md` (RN-TEN-002/003/006/007, RN-ACL-001/004/006 e RN-AUD-001/002), `AppPanelProvider` e serviços de autorização, auditoria e contexto empresarial.

- **EduFlow.** `SchoolIntegrationSettings`, `SchoolIntegrationConnections`, `ManageIntegrations`, `SchoolIntegrationsTest` e `SchoolTransactionalEmail`. Adaptar os conceitos ao SEND sem importar eventos ou dados educacionais.

- **Chait.** `routes/web.php`, `ExternalWebhookController::receive`, `WebhookProcessor::prepare` e `ExternalWebhookTest`. A resposta local de referência para captura é `received`. Não houve teste em produção na elaboração do PRD.

# 7. Critérios de aceite e testes obrigatórios

Executar a suíte em `send_test` com MySQL 8.4 e dados fictícios. Simular DNS e transportes, com bloqueio de saída inesperada. Os testes automatizados independem de credenciais, clientes ou servidores externos reais.

| ID | Cenário | Resultado observável |
| - | - | - |
| CA-INT-01 | Abrir com empresa nova e empresa existente sem configuração | Dois canais não configurados, zero gravações e zero conexões externas. |
| CA-INT-02 | Configurar apenas SMTP ou apenas Chait e depois ambos | Um registro por empresa e canal. Alterar ou testar um preserva o outro. |
| CA-INT-03 | Alternar entre duas empresas e adulterar canal, identificador, estado ou versão | Acesso cruzado e sobrescrita por tela antiga são negados antes da conexão. |
| CA-INT-04 | Tentar pelo menu, URL, Livewire e ação direta sem permissão ou com vínculo inativo | Nenhum dado retornado, nenhuma gravação ou tentativa externa. |
| CA-INT-05 | Salvar, editar, deixar segredo em branco, trocar host SMTP ou substituir URL | Campo vazio mantém o segredo quando permitido. Novo destino SMTP exige senha. Mudança efetiva invalida o teste. Salvamento idêntico preserva o resultado. |
| CA-INT-06 | Testar SMTP em STARTTLS e TLS implícito, inclusive falhas de autenticação e certificado | A mensagem usa o remetente configurado e tem como único destino o endereço informado. Endereço ausente ou inválido impede a tentativa. Exigir TLS e preservar o e-mail global. |
| CA-INT-07 | Simular respostas do Chait e inspecionar o JSON | Somente 200 com `received` verifica. Amostra com os quatro campos do envio comercial, identificador distinto e nenhum telefone utilizável. |
| CA-INT-08 | Testar domínio não autorizado, DNS misto, IP privado, mudança na resolução, redirecionamento e resposta acima de 16 KiB | Nenhuma conexão com destino proibido. Sem confirmação falsa ou dados brutos na interface. |
| CA-INT-09 | Repetir teste com falha após sucesso, desativar e reabilitar | Falha invalida verificação. Desativado conserva configuração e bloqueia teste. Reabilitado exige novo teste. |
| CA-INT-10 | Alterar configuração durante teste, simular clique duplo e exceder o limite | Resultado antigo descartado. Uma tentativa simultânea por canal da empresa. A quarta em 60 s é recusada. |
| CA-INT-11 | Inspecionar banco, HTML, Livewire, mensagens, auditoria e logs com segredos fictícios reconhecíveis | Credenciais cifradas em repouso. Nenhum segredo ou valor cifrado retorna ao navegador ou aparece nos registros técnicos. |
| CA-INT-12 | Testar empresas A e B no mesmo processo e conferir convites administrativos | Remetente, credenciais, trava e limites independentes. Configuração global intacta. |
| CA-INT-13 | Salvar, habilitar, emitir proposta, registrar aceite, receber equipamento e publicar certificado | Nenhum disparo do novo módulo. Só as duas ações explícitas de teste podem acionar os transportes. |
| CA-INT-14 | Homologar em desktop, celular e teclado, incluindo edição só do segredo, Escape e navegação lenta | Estado legível sem depender da cor. Uma única confirmação de descarte, sem perda dos campos comuns durante correção. |

# 8. Entrega ao Codex

> Implemente **DEV-INT-01** no repositório SEND conforme este PRD, em uma única entrega funcional. Antes de editar, leia o `AGENTS.md` e os seis documentos oficiais indicados nele. Confira o estado do repositório e preserve as alterações existentes. Restrinja o escopo a configurações e testes manuais por empresa. Não antecipe nenhum gatilho ou envio de negócio.

- [ ] Entregar migração protegida, modelo, autorização, auditoria, ações, adaptadores, interface responsiva e testes de CA-INT-01 a CA-INT-14.

- [ ] Atualizar os documentos vigentes afetados, a configuração de exemplo e o roteiro de homologação. Diferenciar teste de conexão, habilitação local e entrega ao destinatário.

- [ ] Executar testes específicos, regressão do SEND, Laravel Pint e build. Verificar a interface no navegador. Relatar resultados reais e limitações sem expor credenciais.

- [ ] Registrar separadamente o que foi simulado. A homologação externa, quando houver ambiente autorizado, usa uma conta de administrador de teste e um webhook dedicado em modo Teste. Não contatar clientes, modificar o EduFlow ou o Chait, alterar dados reais, fazer deploy ou push.

**Condição de conclusão.** Cada empresa consegue configurar, testar, corrigir e desativar os canais de forma independente. O restante do sistema conserva seu comportamento. As decisões sobre momentos de envio pertencem a um PRD posterior.
