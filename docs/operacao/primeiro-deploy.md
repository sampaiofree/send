# Primeiro deploy e entrada da primeira empresa

[Operação](README.md) · [Índice](../README.md) · [Roteiro por área](../planejamento/homologacao.md) · [Pendências](../planejamento/pendencias.md) · [Etapas DEV-041 a DEV-045](../planejamento/Planejamento_Desenvolvimento_MVP.md#f09--homologação-e-implantação)

**Planejamento de 24/12/2026.** O objetivo é começar com uma base nova, cadastrar uma empresa comum e percorrer a operação completa com entrega real das mensagens. O roteiro distingue os comandos disponíveis das mudanças que ainda precisam entrar na aplicação. O ensaio e o aceite técnico permanecem pendentes.

## 1. Preparar a instalação

- [ ] **Ensaio local.** Usar a própria instalação do Herd com uma única base operacional, `send_dev` em `127.0.0.1:3307`. Dispensar backup dos dados fictícios descartáveis deste ensaio. Manter `send_test` isolado para o [PHPUnit](../../tests/TestCase.php). A restauração histórica fica fora da aplicação. Não criar outro banco de homologação.
- [ ] Conferir o destino efetivo da aplicação web, terminal, filas e agendador. Ao começar do zero, impedir que sessões, jobs, cache e arquivos anteriores sejam associados a novos registros com os mesmos IDs. A limpeza local fica separada do deploy e das atualizações.
- [ ] Publicar apenas o diretório `public`. Conferir HTTPS e a origem de links em `APP_URL` e `PROPOSAL_PUBLIC_ORIGIN`. Testar o acesso a partir do dispositivo que receberá as mensagens e lerá o QR. O endereço local `send.test` depende da resolução e do certificado de cada dispositivo. Para destinatários externos, usar uma origem HTTPS acessível a eles.
- [ ] Preparar uma versão identificável com os dois lockfiles, PHP 8.5.x em CLI, FPM e workers, MySQL 8.4, Redis, Node e Chrome compatíveis com o renderizador. Conferir a configuração do [projeto](../../README.md) e os requisitos da [arquitetura](../engenharia/Arquitetura_Laravel_MVP.md). Em produção, definir `APP_ENV=production` e `APP_DEBUG=false`. A operação da seção 4 segue as permissões de cada empresa.
- [ ] Seguir o [guia de geração e importação de PDFs](deploy-pdf.md) nas máquinas web e de filas. Escolher o Chrome antes de instalar os pacotes npm. Conferir bibliotecas, fontes, permissões, armazenamento privado e acesso do PHP ao Node.
- [ ] Instalar o [qpdf para o acervo](deploy-pdf.md#leitor-do-acervo) em cada servidor ou contêiner web que recebe certificados. No Debian, instalar o pacote `qpdf` e definir `PDF_QPDF_PATH=/usr/bin/qpdf` se esse for o caminho do executável. Conferir o acesso pelo usuário do PHP-FPM e o diretório temporário privado. O Composer não instala esse programa.
- [ ] Conferir a disponibilidade dos workers de `communications`, `certificates` e demais filas usadas pela versão e do [agendador](../../routes/console.php). Testar geração e leitura privada de PDF. O primeiro acesso do proprietário independe de SMTP.
- [ ] **Implantação com dados reais.** Aplicar RN-AUD-006 e DEV-042 a DEV-045. Registrar versão e procedimento de retorno, verificar backup e restauração de banco e arquivos privados, preservar chaves, históricos e contadores. A dispensa local vale exclusivamente para os dados fictícios deste ensaio.

### Cloudflare R2

- [ ] Siga o [guia de configuração inicial do R2](cloudflare-r2.md#configuração-inicial). O padrão local é `PRIVATE_FILESYSTEM_DISK=private`. A ativação de `r2` vale para as novas gravações de todas as empresas. Prepare os buckets e o acesso aos arquivos anteriores antes da transição.
- [ ] Registre a [homologação com buckets reais](cloudflare-r2.md#homologação) e confira o [procedimento de retorno ao disco local](cloudflare-r2.md#retorno-ao-disco-local).

## 2. Comandos existentes

Na preparação da versão, validar a plataforma e construir os ativos. A instalação sem dependências de desenvolvimento se destina ao artefato de implantação. Executar a suíte automatizada separadamente no ambiente de testes.

Os comandos npm pressupõem o download do Chrome pelo Puppeteer. Antes de executá-los, escolher o [procedimento de instalação do Chrome](deploy-pdf.md#2-instalar-a-versão-do-projeto-e-o-chrome) e usar os comandos npm dessa opção uma única vez. Manter o Puppeteer e os modelos na versão publicada.

```bash
php -v
php -m
composer validate --strict
composer check-platform-reqs --lock --no-dev
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
composer check-platform-reqs --no-dev
npm ci --include=dev
npm run build
```

Em instalação nova, gerar a chave uma única vez com `php artisan key:generate` se o ambiente ainda não recebeu uma chave. Confirmar o destino antes de gravar. Com a aplicação configurada, inicializar a estrutura e o catálogo global de permissões.

```bash
php artisan migrate
php artisan db:seed --class=PermissionSeeder
php artisan migrate:status
```

O [catálogo](../../database/seeders/PermissionSeeder.php) inclui as chaves ausentes. As migrations registram versões de modelos. A empresa começa sem registros operacionais e recebe a configuração inicial da série de Atendimentos.

Criar o **primeiro Super Admin pelo terminal** confiável, uma vez por instalação.

```bash
php artisan send:bootstrap-platform-admin
```

O [comando](../../app/Console/Commands/BootstrapPlatformAdministrator.php) pede nome, e-mail, senha e confirmação, registra a criação em auditoria e recusa nova inicialização se já houver administrador SaaS. Acessar `/admin/login` e conferir a lista em `/admin/empresas`. A conta global permanece separada da equipe. Em atualizações, preservar a conta. A identificação de proprietários antigos é específica de bases com legado.

## 3. Cadastro da empresa e primeiro acesso

**Implementado localmente · 26/12/2026.** O Super Admin informa a empresa e os dados do proprietário. A mesma transação cria a empresa, a conta nova, a titularidade, o catálogo de permissões e a auditoria. A empresa começa sem perfis e sem exemplos operacionais. Em **Equipe e permissões → Perfis**, o responsável pode criar perfis próprios ou usar **Importar modelo**. A confirmação cria apenas os nomes ausentes e preserva todos os usuários, perfis e atribuições.

[Salvar empresa](../../app/Actions/Platform/SaveTenant.php) exige um e-mail inédito para o titular. Unidades podem ser cadastradas com tipo livre desde o primeiro acesso. Convites legados continuam com os perfis anteriores. O operador SaaS permanece separado da equipe. [Verificação local](../evidencias/Primeiro-acesso/README.md).

| Perfil | Permissões iniciais resumidas |
|---|---|
| Atendimento | Gerir clientes, equipamentos e solicitações. Receber e devolver equipamentos. |
| Comercial | Gerir clientes, consultar e converter solicitações, elaborar, enviar e acompanhar propostas, registrar decisões e preparar, liberar e conciliar OS. |
| Laboratório | Gerir equipamentos, registrar execução e elaborar documentos dos itens autorizados. |

O titular pode ajustar os [perfis e permissões](../modulos/administracao/SEND-PRD-Equipe-e-Permissoes-v1.0.md#41-três-perfis-de-partida). Validar a distribuição com a SEND, inclusive a liberação de OS. Os nomes dos perfis não concedem autoridade. Aplicam-se RN-TEN-002/003/006, RN-ACL-001–006 e EQ-01 a EQ-07.

**Com R2 ativo**, siga o [checklist de nova empresa](cloudflare-r2.md#nova-empresa) após salvar. O nome previsto aparece na lista do Super Admin. A criação do bucket é manual.

1. **Acesso direto.** Gerar uma senha temporária ao cadastrar o proprietário. O Super Admin a entrega diretamente ao titular, que já pode entrar em `/app/login` sem convite ou confirmação por e-mail. O acesso inicial independe de SMTP. A recuperação de acesso e os convites da equipe são operações distintas.
2. **Troca obrigatória.** A janela mostra a senha uma vez. O titular tem 24 horas para iniciar o acesso e até 10 minutos para escolher a senha pessoal, dentro da validade da temporária. Antes da troca, **Ações → Gerar nova senha temporária** substitui a anterior. Após a troca, a ação fica indisponível.
3. **Configuração inicial.** Na [Visão geral](../../app/Filament/Pages/Overview.php), conferir o progresso e abrir cada pendência pelo link autorizado. Perfis restritos veem as etapas que podem resolver e orientação para pedir ajuda nas demais. O checklist recolhe quando a empresa pode iniciar atendimentos.

| Etapa | Requisito para liberar novos atendimentos |
|---|---|
| Empresa | Razão social, CNPJ, e-mail, telefone, fuso e endereço com logradouro, número, bairro, cidade, estado, código postal e país. No Brasil, aplicar o CEP e o catálogo estadual e municipal. O cadastro admite salvamento parcial. |
| Numeração | Confirmar o formato e o primeiro número livre de Atendimento. **Importar modelo** confirma a série contínua desde 1 quando pendente e cria as séries anuais ausentes de certificados e laudos com cinco dígitos. Preservar séries personalizadas, inativas e históricas. |
| Serviços | Cadastrar ao menos um serviço ativo em categoria ativa. |
| Equipamentos | Um serviço ativo em categoria ativa com Todos os tipos dispensa tipos prévios. Se todos os serviços utilizáveis forem específicos, exigir pelo menos um tipo ativo compatível. |
| Armazenamento privado | Verificar gravação, leitura e remoção do objeto temporário. Resultado local válido por um minuto. Para R2 ou S3, manter o agendador ativo e o cache compartilhado. A verificação ocorre a cada dez minutos e expira em 30 minutos. O responsável com `company.manage` pode repetir o teste. |

A validação ocorre também no servidor antes de salvar solicitação nova ou proposta direta. Se o cadastro voltar a ficar incompleto, conservar acesso, correções, conversão de solicitação já registrada, custódia, histórico e repetições idempotentes. Empresas anteriores à mudança conservam a operação e a configuração existentes.

**Etapas seguintes.** Logotipo, inscrição estadual, site, textos padrão, perfis e canais são opcionais para iniciar. A emissão da proposta exige os campos do documento, inclusive as condições técnicas e gerais. Conferir o renderizador de PDF e o acesso ao logotipo quando cadastrado. Verificar origem pública HTTPS para links, canal habilitado e testado e fila `communications` para o envio. Conferir séries, modelos e requisitos técnicos antes de emitir certificados e laudos. [Evidências locais](../evidencias/Configuracao-inicial/README.md).

## 4. Operação e empresas anteriores

Empresas novas recebem `service_case_format` com início em 1, uma posição mínima, sem prefixo, sufixo, ano ou reinício anual. A inclusão da empresa não reserva números. A permissão de numeração permite editar essa série antes do primeiro uso. O primeiro salvamento válido atribui o número. A proposta o herda na emissão e a OS, na liberação.

Em bases anteriores sem formato, verificar histórico e definir o primeiro número livre com o responsável. Simular com `php artisan send:service-cases EMPRESA INICIAL`. Conferir o relatório e aplicar com os mesmos argumentos e `--apply` somente se não houver exceções. O valor 1 foi adotado para a SEND vazia. Conservar séries e contadores anteriores. A navegação anterior permanece até a conciliação.

Usar `APP_URL` e `PROPOSAL_PUBLIC_ORIGIN` HTTPS, `DOCUMENT_VERIFICATION_URL` quando diferente e `CHAIT_ALLOWED_HOSTS` com os domínios autorizados. Substituir os endereços do Herd por origens alcançáveis pelos destinatários na instalação pública. Após atualizar a configuração, recarregar cache e workers. Drenar filas de demonstração antes de remover seus processadores. Conferir entregas pendentes antes de ativar o transporte externo.

| Frente | Trabalho para o ensaio com empresa comum |
|---|---|
| Atendimento, proposta e OS | Validar o menu por perfil, a numeração compartilhada, links externos, aceite único, abertura e liberação separadas. |
| Cadastros na importação | Aplicar as [migrations 235908 e 235909](../engenharia/schema.md#importação-e-comunicações--26122026) antes de processar novos convites. Recarregar os workers da fila `certificates`. Validar unidade, contato, autorização restrita e aceite do convite da primeira entrega. Convites antigos sem vínculo com a entrega não recebem permissões novas. Se necessário, emitir novo convite pela gestão de clientes. |
| Certificados, QR e portal | Validar execução, elaboração, conferência, autorização técnica vigente, publicação, importação, revisão, cancelamento, consulta mínima pelo QR e entrega privada por contato. Preservar a integridade de documentos anteriores e resolver conflitos de migração. A emissão oficial depende dos aceites aplicáveis, incluindo PV-03/04. |
| Proprietário e equipe | Criar o titular diretamente com senha temporária. Em Usuários, cadastrar funcionários com perfil e senha temporária. Configurar o SMTP da empresa para usar a alternativa por convite. A recuperação administrativa usa o canal próprio da plataforma. |
| Propostas e WhatsApp | Configurar e testar [SMTP empresarial e Chait](../modulos/integracoes/DEV-INT-01-integracoes.md) por empresa, filas, envio, acesso externo ao PDF e histórico. Validar o recebimento do aviso de certificado pelo Chait. |
| Acesso ao portal | Validar convite, recuperação e aviso de certificado com SMTP ativo e verificado da própria empresa. Em Clientes → Contatos → Enviar acesso ao portal, usar um destinatário autorizado. Se a empresa usar WhatsApp, verificar o Chait no modo Ativo e confirmar que somente o link de entrada chega pelo telefone. Conferir o resultado de cada canal antes de repetir o envio. O convite de ativação segue exclusivamente pelo SMTP da empresa. |

## 5. Critérios de saída

- [ ] Executar o [teste do leitor do acervo](deploy-pdf.md#teste-do-leitor-do-acervo) em cada instância web após atualizar o cache de configuração. Registrar a versão do qpdf e o resultado. No ensaio pelo painel, conferir a preservação do PDF e do hash, sem enviar mensagens. Se o leitor falhar, corrigir antes de liberar a importação de PDFs modernos.
- [ ] Executar o [teste do gerador de PDFs](deploy-pdf.md#4-validar-após-o-deploy) com o ambiente de cada serviço e registrar o resultado. Verificar os PDFs de proposta, OS, recibo e certificado, o acesso privado, a fila e o QR. Em falha, seguir o [diagnóstico e retorno](deploy-pdf.md#5-diagnóstico-e-retorno).
- [ ] Repetir a preparação da versão sem duplicar contas, reconfigurar perfis ou reiniciar sequências. Simular falha na carga do catálogo de permissões e confirmar que não sobra empresa parcialmente criada.
- [ ] Criar o proprietário com SMTP ausente. Verificar entrada direta, troca da senha temporária, rejeição da senha antiga e tratamento de e-mail existente. Conferir a ausência de convites e de segredos nas evidências.
- [ ] Percorrer o [roteiro por área](../planejamento/homologacao.md) com destinatários autorizados. Conferir envio, chegada, link, falha, repetição e revogação, sem registrar tokens ou senhas nas evidências.
- [ ] Conferir o checklist no primeiro acesso e após configuração parcial, em computador e celular. Repetir com uma segunda empresa e verificar isolamento de acessos, filas, documentos e progresso.
- [ ] Registrar ambiente, versão, data, responsável, resultado, desvios e reteste. Em falha, suspender envios afetados, preservar evidências e conferir entregas pendentes antes de repetir. Validar o procedimento de retorno e registrar a decisão da SEND antes da implantação piloto.

**Verificação local inicial de 24/12/2026.** Na época da consulta, o MySQL do projeto na porta 3307 listou `send_dev`, `send_test` e `send_restore_dev042_20261219_171845`. Nenhuma base `send_homolog` apareceu nessa instância. O PHP CLI reportou 8.5.1. A validação do Composer, a checagem de plataforma do lock local e a consulta à ajuda do comando de Super Admin passaram. A migration 000010 foi aplicada no desenvolvimento sem limpeza. O [teste de cadastro e acesso](../evidencias/Primeiro-acesso/README.md) usou a base de testes. O ensaio do zero e as entregas externas continuam pendentes.
