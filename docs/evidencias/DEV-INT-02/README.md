# DEV-INT-02 · Envio manual de propostas

Implementação local de 20/12/2026. [PRD e critérios](../../modulos/integracoes/DEV-INT-02-envio-de-propostas.md). A homologação com provedores reais e a liberação produtiva continuam pendentes.

## E-mails institucionais

**27/12/2026 · RF-COM-05, RN-COM-01/02/03 e RN-POR-007.** Em **Configurações → Comunicações → Modelos de mensagens**, **Editar** atualiza a prévia durante a edição. **Prévia e teste** usa o modelo salvo. **Enviar teste para mim** exige SMTP verificado e entrega a amostra somente à conta do operador. A permissão é `message_templates.manage`, em **Configurações da empresa**. Não há permissão nova. A amostra tem botão inativo e não abre acesso a proposta, portal ou certificado.

- [E-mail completo no computador](institucional/email-1440.png) · [E-mail no celular](institucional/email-390.png)
- [Modelos](institucional/modelos-390.png) · [Prévia no painel](institucional/previa-1440.png) · [Simulação de celular](institucional/previa-celular-1440.png) · [Painel no celular](institucional/previa-390.png)

**Validação local.** A seleção de 89 testes passou com 1.348 asserções em PHP 8.5.1 e MySQL. Inclui `IntegrationSettingsTest`, `MessageTemplatesTest`, `PermissionGroupsTest`, testes de portal e acervo, além de cenários de arquivos privados, emissão e compartilhamento. A cobertura inclui autorização, limite de tentativas, destino fixo, falha de transporte, isolamento por empresa, versões de mensagem, preservação do logotipo da proposta emitida e acesso ao portal. O [roteiro em Chrome](../../../tests/Browser/integrations.cjs) usa dados fictícios e confere a prévia isolada, logotipo, controles de largura, teclado, atualização durante a edição e descarte. O roteiro passou novamente com 77 asserções após a inclusão do CNPJ fictício no rodapé. Build do Vite, Pint nos arquivos modificados e sintaxe do roteiro passaram.

O [modelo institucional](../../../resources/views/mail/institutional.blade.php) atende propostas, avisos de certificado, convite, acesso e recuperação do portal. O SMTP foi simulado. Conferir a renderização do logotipo incorporado, a alternativa em texto e os botões em caixas reais na homologação da SEND.

## Roteiro de uso

1. Em **Configurações → Comunicações → Modelos de mensagens**, confira **Edição antes do envio**. A preferência fica em **Integrações** para quem tem apenas `company.manage`. Por padrão só o modelo vigente é usado. Em **Modelos de mensagens**, edite o assunto e o corpo, confira a prévia fictícia e salve. Restaurar o padrão preserva as versões anteriores.
2. Abra [**Atendimentos → Proposta → Enviar ao cliente**](../DEV-ATD/README.md#envio-da-proposta-na-ficha) ou, na navegação anterior, **Comercial → Propostas**. Consulte uma revisão emitida, vigente, válida e aguardando resposta. Em **Enviar ao cliente**, abra o PDF interno. Para compartilhar por conta própria, use **Copiar link público**. A URL dá acesso a qualquer pessoa que a receba. A cópia independe de SMTP e Chait e não cria lote.
3. Escolha os canais e os destinos. Valide números de WhatsApp, dados alterados e inclusões manuais. Dois e-mails principais são independentes. Para cópias visíveis, selecione apenas um principal. Confira o texto de cada pessoa em **Conferir envio**. Só **Enviar ao cliente** confirma o lote.
4. Em **Histórico de envios**, filtre por revisão, canal e situação. Consulte os detalhes. O aceite SMTP e o processamento pelo Chait não provam chegada ou leitura. Confira resultados incertos diretamente no provedor. **Reenviar** prepara um novo envio individual e exige confirmação.
5. No menu do link, revogue com motivo. Todos os destinatários perdem acesso e as pendências são canceladas. Uma chamada já iniciada pode terminar. O aceite ou a recusa bloqueia novos envios e mantém a consulta anterior até o fim da validade local. Um novo rascunho preserva o link. Emitir a próxima revisão invalida a anterior.

| Capturas com dados fictícios | Computador | Celular |
|---|---|---|
| Destinatários | [1440 px](envio-1440.png) | [390 px](envio-390.png) |
| Conferência | [1440 px](conferencia-1440.png) | [390 px](conferencia-390.png) |

## Preparação e acesso

- A migração incremental `2026_12_20_000056_create_proposal_communications` foi aplicada em `send_test` e `send_dev`. Preservar a chave de criptografia da aplicação. A execução local de `php artisan send:preview --communications` acrescentou as permissões ao papel fictício exclusivo do Atlas. O comando não troca a senha nem prepara novos clientes.
- Novas empresas recebem as chaves pelo catálogo e pelos papéis provisionados. Administrador recebe todas. Comercial recebe compartilhamento e histórico. Técnico permanece sem estas permissões. Exigir sempre consulta autorizada à proposta. A habilitação das integrações e a preferência empresarial exigem `company.manage`.
- Para empresas existentes, validar o mapa de slug, ID do vínculo administrador ativo e ID do papel autorizado. Conferir a atribuição e os outros titulares do papel antes de incluí-lo. Os eventos `administrator_invite.claimed` indicam o vínculo e o papel de origem. O comando de provisionamento confiável `php artisan send:grant-communications SLUG VINCULO PAPEL` valida o mapa e as capacidades administrativas, acrescenta apenas as três chaves ausentes e registra `role.communications_provisioned` com os IDs e a origem CLI. Não houve execução em empresas reais. Para os demais papéis, o administrador autorizado usa **Equipe e permissões → Papéis**.
- A demonstração permanece limitada a ambiente local, `UI_PREVIEW_ENABLED=true` e empresas `ui-preview-*`. A exceção de testes usa a base isolada. Nenhum painel produtivo foi liberado.

## Operação

**Desenvolvimento local.** Para atualizar o código entre tarefas, usar `php artisan queue:listen redis --queue=communications --tries=1 --timeout=60` em uma sessão dedicada. A fila padrão e a prévia do painel são independentes desse processo. Se um e-mail sair com o modelo anterior, conferir a hora de início do processador e o diretório da aplicação. Um sinal recente confirma que o processo consulta a fila, mas não identifica a versão carregada. Evitar processadores antigos concorrentes. Em ambiente supervisionado, seguir o [procedimento de implantação](../../operacao/deploy-pdf.md).

**Conferência local de 27/12/2026.** O processador persistente já havia enviado uma proposta antes da alteração do modelo. Após a troca pelo listener, verificamos a renovação dos processos, sinal recente e fila vazia. A montagem em memória da revisão, com texto fictício e endereço inativo, gerou HTML, logotipo incorporado, botão e alternativa em texto simples. Quatro testes com transporte simulado passaram com 68 asserções. Nenhuma entrega foi repetida. A verificação não inspecionou a mensagem recebida na caixa postal.

Definir `PROPOSAL_PUBLIC_ORIGIN` com origem HTTPS confiável, sem caminho. O endereço local do Herd é `https://send.test`. O endereço local não é acessível a clientes externos. Conferir DNS, certificado e origem antes da homologação autorizada. Limitar GET e HEAD a 30 solicitações por minuto por IP. O servidor lê o arquivo original em disco privado, verifica tamanho e SHA-256 e devolve o PDF inline. Um pedido parcial passa pelas mesmas validações e recebe o arquivo completo. A rota de certificados permanece separada.

Não gravar caminho real de `/p/`, tokens, URLs de webhook, dados de formulário, corpos Livewire, parâmetros SQL ou respostas dos provedores em logs. Usar a identificação da rota e os códigos de resultado. No proxy, mapear o caminho para `/p/[protegido]` antes de registrar, omitindo a linha de requisição original, parâmetros e Referer. Aplicar a mesma máscara a erros, APM e traces. Conferir a configuração no ambiente de destino antes de liberar o compartilhamento. Nenhum proxy ou agente externo foi modificado.

Usar PHP 8.5, Redis compartilhado, a mesma chave e o mesmo storage do painel. A fila dedicada recebe apenas os identificadores da empresa, ator e entrega. A verificação de contexto é repetida por job. Executar na implantação autorizada com a conexão Redis e visibilidade de 90 s ou superior.

```sh
php artisan queue:work redis --queue=communications --tries=1 --timeout=45
php artisan send:recover-proposals SLUG
```

A aba **Integrações** mostra o sinal recente do processador da fila `communications`. Um processo que só atende a fila padrão não atende essa fila. O primeiro comando é o worker. O segundo é a recuperação operacional sob demanda. DNS e transporte compartilham prazo de 12 s. O WhatsApp usa uma trava por empresa e número com espera máxima de 15 s e duração de 60 s. Monitorar `proposal.queue_unavailable`, `proposal.destination_busy`, `proposal.delivery_result` e pendências com mais de dois minutos. Depois de normalizar a fila, o comando de recuperação reenfileira apenas as pendências antigas. Se o processamento já começou, marca o registro antigo como **Sem confirmação** e encerra a tentativa. Conferir o provedor antes de qualquer reenvio manual. Não repetir chamadas externas por conta própria.

## Integrações e homologação externa

O SMTP usa a conta da empresa verificada, texto simples e um envelope por endereço. O SMTP administrativo permanece separado. O teste de integração usa um único e-mail informado pelo operador para aquela tentativa. Ver [DEV-INT-01](../DEV-INT-01/README.md).

No Chait, cadastrar em `CHAIT_ALLOWED_HOSTS` apenas domínios exatos. Em modo Teste, capture novamente a amostra de **Integrações**. Confira os quatro campos em **Ver exemplo de teste**. Mapeie `whatsapp` para o telefone e `nome` para o contato, preservando nomes existentes no CRM. Encaminhe `mensagem` intacta pelo fluxo publicado, imediato e sem condição do webhook dedicado. Remova filtros antigos por `evento` antes de voltar ao modo Ativo. O Chait usa `event_id` para reconhecer repetições.

Manter `CHAIT_COMMERCIAL_ENABLED=false` por padrão. Somente em homologação externa autorizada, usar caixa SMTP controlada, workspace dedicado e telefone de teste. Habilitar temporariamente o canal comercial nesse ambiente e confirmar duas propostas distintas para o mesmo número. Verificar as duas mensagens recebidas e comparar os dois PDFs com os originais. A trava local não controla a execução assíncrona do Chait. Em caso de perda ou troca do texto, desativar o canal e solicitar ao Chait que preserve a mensagem por execução. A cópia e o SMTP permanecem independentes.

## Verificações locais

Veja a [verificação conjunta do webhook](../DEV-INT-01/README.md#webhook-do-chait--23122026) para o formato usado a partir de 23/12/2026.

As verificações usam MySQL 8.4 em `send_test`, armazenamento privado de teste, propostas fictícias e relógio controlado. `ProposalSharingTest` simula DNS, SMTP, resposta HTTP do Chait e despacho dos jobs. O teste do worker executa o middleware e a rotina de processamento. A regressão geral também executa jobs Redis de documentos. `RequestConversionConcurrencyTest` usa dois processos e conexões MySQL independentes. O teste de Chrome encaminha o HTML e as atualizações Livewire ao PHPUnit, sem acessar serviços externos.

| Critério | Evidência e alcance |
|---|---|
| CA-COM-01 | `GuardsBusinessFlows` protege recebimento, formalização, decisão e publicação contra chamadas comerciais. O teste de recusa verifica a ausência de agendamento implícito pelo fluxo manual. |
| CA-COM-02 | Abrir e fechar sem criar link. Cópia e revogação por Livewire sem canais configurados. |
| CA-COM-03 | Solicitante ativo com dois telefones, contato adicional, cliente sem solicitante, remoção de inativo e mudança de endereço. |
| CA-COM-04 | Endereço manual, normalização de telefone, deduplicação, nomes conflitantes, identificador inválido e rejeição de cabeçalhos injetados. |
| CA-COM-05 | Dois principais privados e um WhatsApp. Conferência das saudações, eventos e PDF comum. |
| CA-COM-06 | Um principal, duas cópias, três envelopes SMTP individuais. Reenvio de um CC sem os demais. |
| CA-COM-07 | Recusa de texto adulterado no Livewire, personalização de um lote, volta ao texto vigente e bloqueio após desligar a chave. |
| CA-COM-08 | Edição e restauração no Filament, versões concorrentes, isolamento, variáveis inválidas e validação do assunto. |
| CA-COM-09 | Alteração de modelo ou contato invalida a conferência. A versão de integração é conferida no processamento. |
| CA-COM-10 | Acesso cruzado negado, ocultação de ações e histórico após revogação, atualização administrativa idempotente por IDs. |
| CA-COM-11 | Duas cópias simultâneas retornam o mesmo digest. PDF byte a byte e nenhuma entrega criada pela cópia. |
| CA-COM-12 | Rascunho preserva consulta. Emissão posterior bloqueia a URL antiga. |
| CA-COM-13 | Fim do dia no fuso local após aceite e prazo encerrado após recusa. |
| CA-COM-14 | Revogação apaga o token recuperável e cancela as pendências. Nova cópia gera URL diferente. |
| CA-COM-15 | HTTP, token inválido, empresa inativa, arquivo corrompido, HEAD, Range, cabeçalhos de proteção e limite por IP. Conferir logs do proxy e APM na implantação autorizada. |
| CA-COM-16 | Teste e envio comercial em duas empresas no mesmo processo. Conferência de credenciais, remetente e ausência de anexo por adaptador simulado. |
| CA-COM-17 | Verificação das quatro chaves comuns ao teste e ao envio, da mensagem completa no reenvio e dos retornos de processamento, teste, conflito, aviso, duplicação, rejeição e resposta ilegível. |
| CA-COM-18 | Confirmação repetida, chave divergente, rollback, job duplicado e recuperação de pendências. Interrupção simulada por tentativa em andamento com prazo ultrapassado. |
| CA-COM-19 | Troca de versão da integração, revogação de acesso e operador inativo. Limpeza do contexto entre jobs. |
| CA-COM-20 | Falha isolada no WhatsApp e novo evento vinculado sem repetir e-mails. |
| CA-COM-21 | Texto histórico cifrado, URL protegida, inspeção de auditoria e job serializado. |
| CA-COM-22 | Chrome a 1440 e 390 px, teclado, Escape, confirmação de descarte, preservação dos campos, prévia e confirmação, navegação com 1,6 s de atraso. |
| CA-COM-23 | Pendente de homologação externa autorizada. As simulações não demonstram execução do fluxo no Chait. |

### Comandos de validação

```sh
php -v
php -m
php85-fpm -m
composer validate
composer check-platform-reqs --lock
export PDF_CHROME_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'
export PUPPETEER_EXECUTABLE_PATH="$PDF_CHROME_PATH"
export SEND_PROPOSAL_SCREENSHOTS="$PWD/docs/evidencias/DEV-INT-02"
php -d memory_limit=512M vendor/bin/phpunit tests/Feature/Proposals/ProposalSharingTest.php
PDF_TEST_REDIS=true php -d memory_limit=512M vendor/bin/phpunit
vendor/bin/pint --test
npm run build
git diff --check
```

### Resultado de 20/12/2026

PHP 8.5.1 do Herd. Conferidos módulos CLI e FPM, validação do Composer e requisitos do lockfile. Nenhuma dependência instalada. Pint, build Vite e verificação de espaços do Git passaram. A consulta aos logs da aplicação não encontrou ocorrências da URL com token de 64 caracteres nem dos endereços fictícios inspecionados.

A primeira regressão carregou a definição anterior do limitador enquanto a rota estava sendo atualizada. A execução integral em processo novo passou com **351 testes e 5.683 asserções** em 4 min 45 s, com Chrome, Redis e concorrência MySQL. A fixture de bloqueio de conta foi corrigida para persistir a desativação do usuário.

O domínio local inicialmente apresentava certificado incompatível. Com autorização explícita, `herd secure send --no-interaction` criou o certificado de `send.test` e reiniciou o Nginx do Herd. A verificação pelo nome local resolveu para `127.0.0.1` com TLS válido e HTTP 200 em `/app/login`. A chamada HTTPS com token fictício inválido devolveu HTTP 404 e os cabeçalhos de privacidade. O PDF válido foi verificado na base isolada. A checagem da base de desenvolvimento encontrou as três permissões no papel de demonstração, zero links e zero lotes. Nenhum provedor externo recebeu chamadas de teste ou comerciais.

Após reforçar as asserções de consulta anônima e ausência de envio na recusa, a execução isolada de `ProposalSharingTest.php` passou com **21 testes e 276 asserções** em 26 s. As simulações de transporte não substituem a comprovação de entrega em caixa controlada e a verificação de dois PDFs distintos pelo mesmo telefone no Chait.
