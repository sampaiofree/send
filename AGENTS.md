# AGENTS.md — instruções para desenvolvimento

## Contexto

Sistema Laravel multiempresa para gestão de serviços de inspeção e certificados. Cliente piloto: SEND. Interface em português; código, classes, tabelas e campos em inglês. O objetivo prioritário é emitir e disponibilizar certificados com segurança.

Antes de alterar código, consulte o [índice da documentação](docs/README.md) e leia os documentos oficiais do projeto:

- [PRD_1.md](docs/produto/PRD_1.md)
- [BRD_2.md](docs/produto/BRD_2.md)
- [Modelagem_Banco_Dados_MVP.md](docs/engenharia/Modelagem_Banco_Dados_MVP.md)
- [Arquitetura_Laravel_MVP.md](docs/engenharia/Arquitetura_Laravel_MVP.md)
- [Mapa_Telas_Navegacao_MVP.md](docs/ux/Mapa_Telas_Navegacao_MVP.md)
- [Planejamento_Desenvolvimento_MVP.md](docs/planejamento/Planejamento_Desenvolvimento_MVP.md)

Confira também o [estado atual](docs/planejamento/estado-atual.md), as [pendências](docs/planejamento/pendencias.md) e as especificações do módulo alterado. Ao entregar uma mudança, atualize os documentos afetados, os estados e as evidências na mesma entrega. Registros em `docs/historico/` e capturas antigas documentam a época da entrega. Não os use como instrução para repetir uma tarefa ou como comprovação de homologação atual.

Se houver conflito, identifique a regra RN/PV e peça decisão antes de inventar novo requisito. A stack e os ADRs ratificados em 17/12/2026 constam na arquitetura. As demais decisões aguardam ratificação. Inspecione `composer.json`, `composer.lock`, estrutura e testes antes de alterar stack. Não atualize major sem autorização. Respeite padrões do repositório, salvo conflito explícito de segurança ou regra aprovada.

## Stack aprovada — 17/12/2026

PHP 8.5.x, Laravel 13.x, Filament 5.x, Livewire 4.x, Tailwind CSS 4.x, MySQL 8.4 LTS, Redis, Laravel Herd, monólito modular e RBAC próprio com Gates e Policies. O MySQL local roda em Docker na porta 3307, com bases e usuários separados para desenvolvimento e testes. Redis dedicado ao projeto na porta 6380.

## Plataforma aprovada — PHP 8.5

- Usar PHP 8.5.x em desenvolvimento, CI, servidor web, workers e produção (ADR-08 aprovado em 17/12/2026). Priorizar o ambiente local com Laravel Herd. Usar patch atualizado da série 8.5.
- Na DEV-002, alinhar o requisito `php` do Composer a `~8.5.0`, revisar a configuração `config.platform.php` e resolver os pacotes com os requisitos de plataforma ativos. Preservar e versionar o lockfile resultante.
- Antes de implementar, verificar versão real (`php -v`), extensões (`php -m`), `composer validate` e `composer check-platform-reqs --lock`. Repetir a verificação após a instalação das dependências e executar os testes no PHP 8.5. Validar extensões também no PHP-FPM quando aplicável, conforme a arquitetura.
- Nunca usar `--ignore-platform-reqs`, `--ignore-platform-req`, simular extensões ausentes ou desabilitar o bloqueio de avisos de segurança para contornar incompatibilidades. Resolver a causa, selecionar versão compatível e registrar impedimentos reais.
- Nesta etapa, foco no desenvolvimento local. Antes do futuro deploy, confirmar a plataforma real do servidor (CLI, FPM, filas, extensões e dependências externas do renderizador PDF), executar `composer check-platform-reqs --no-dev` e registrar o resultado. A validação local ou uma resolução simulada não equivale à validação do ambiente de produção.

## Regras inegociáveis

- Tenant isolado em cada operação; portal exige também cliente autorizado. Nunca confiar em `tenant_id`/`customer_id` do navegador. Scopes, policies, FKs compostas e contexto de fila/cache/arquivo devem preservar isolamento. Não desabilitar global scopes para corrigir bug de acesso.
- O cadastro de equipamentos é a base permanente de instrumentos dos clientes. Cadastro básico e edição de especificações são independentes. Especificações técnicas são opcionais no cadastro e complementação; validar os valores informados pelo schema associado, preservar versões e valores registrados e exigir completude técnica aplicável nas futuras etapas de conferência e aprovação. Resultados metrológicos pertencem à execução.
- Em todas as empresas, o primeiro aceite válido da proposta cria uma única OS em **Aguardando abertura** (RN-OS-002). Somente **Abrir OS** com work_orders.manage inicia o planejamento e registra a pessoa e o instante da abertura. Quem abre assume a coordenação inicial. A liberação é manual, com numeração e autorização próprias. Bloquear criação direta e vínculo manual. Preservar vínculos e devoluções legados. Antes do aceite, registrar a custódia por equipamento na Solicitação do Cliente salva. Depois, continuar pela OS com o mesmo histórico e evidências. Manter as OS diretas anteriores como legado, sem liberar rascunhos sem proposta aprovada. Permitir cadastrar ou selecionar ativo no recebimento ou execução em campo. Em campo, recebimento físico é opcional. O técnico autorizado pode complementar especificações durante a execução. O evento de recebimento não implica liberação da OS ou autorização para executar serviços.
- Nunca confundir o serviço planejado com a execução real. Registrar divergências e evidências sem sobrescrever OS original. Registrar serviço adicional não concede autorização para executá-lo.
- Uma OS pode liberar certificados individualmente; bloquear apenas documentos com pendências impeditivas próprias/aplicáveis.
- Documento publicado não pode ser editado, apagado ou regenerado a partir de dados atuais. Corrigir por revisão; preservar PDF, hash, snapshots e histórico. Cancelamento não reativa revisão antiga.
- Aprovação técnica depende de autorização vigente e conteúdo exato, não só do papel. Não publicar rascunho, PDF falho ou documento alterado após aprovação. Não modificar PDF já assinado sem procedimento homologado.
- QR público usa token opaco por revisão e projeção mínima. Não expor PDF publicamente. Próxima intervenção não equivale à autenticidade do certificado.
- No Atendimento centralizado, numerar no primeiro salvamento válido. Proposta e OS herdam a referência em registros tipados distintos na emissão e na liberação. Preservar números anteriores e séries de certificados e laudos. Consultar [DEV-ATD](docs/modulos/atendimento/SEND-PRD-Atendimento-Centralizado-v1.0.md).
- Sequência por tenant/série/período com transação, lock e constraint; nunca `MAX+1`. Não reaproveitar reservas canceladas.
- Prazos por equipamento + serviço, com histórico; não impor validade universal. Cálculos metrológicos continuam externos. Padrões manuais no certificado, sem módulo de gestão no MVP.

## Organização do trabalho

Por padrão, o agente principal delega o frontend a um agente e o backend a outro. Cabe ao agente principal supervisionar, revisar a integração, ajustar ou reorientar o trabalho e aprovar a entrega após a validação. Os agentes de frontend e backend trabalham no escopo recebido, sem repetir a delegação.

## Implementação

Usar monólito modular, Eloquent, Policies, Actions para casos de uso críticos, Enums PHP e services apenas para responsabilidades reutilizadas. CRUD simples sem camadas artificiais. Validação de formato na entrada e invariantes nas Actions. Proibir lógica crítica espalhada por callbacks de UI. Uma única fonte RBAC; conferir ADR-02 antes de instalar pacote. Transações curtas; jobs depois do commit, idempotentes, com contexto explícito e limpeza entre execuções. Arquivos privados, sem path fornecido pelo navegador. Usar tipos decimais para valores comerciais; não recalcular metrologia. Templates Blade allowlist, versionados, sem executar código fornecido por tenant.

## Permissões de novos módulos e funcionalidades

Ao criar ou alterar uma funcionalidade empresarial, identificar na implementação e na entrega as ações protegidas e as permissões que serão reutilizadas ou criadas. Seguir a seção 7.2 de `docs/engenharia/Arquitetura_Laravel_MVP.md` e o checklist da seção 5 de `docs/planejamento/Planejamento_Desenvolvimento_MVP.md`.

- Para cada nova permissão, adicionar a chave, o rótulo amigável e a descrição em português em `app/Enums/PermissionKey.php`. Associá-la **uma única vez** à categoria adequada em `app/Filament/Support/PermissionGroups.php`, na tela Equipe e permissões → Perfis. Conferir a categoria também quando o alcance de uma permissão mudar.
- Validar a autorização no servidor, o acesso total do proprietário e a atuação restrita. Preservar perfis personalizados, atribuições existentes e exigências técnicas.
- Executar `vendor/bin/phpunit tests/Unit/PermissionGroupsTest.php` ao alterar o catálogo ou as categorias, além dos testes de acesso permitido e negado da funcionalidade. Atualizar a documentação afetada e informar a categoria na entrega.

## Interface

Organizar a navegação empresarial nesta ordem: Visão geral, Comercial (Atendimentos), Operacional (Certificados), Cadastros (Clientes, Equipamentos e Instrumentos) e Configurações. Exibir somente módulos efetivamente implementados e autorizados, omitindo grupos vazios. Toda funcionalidade operacional implementada deve estar disponível às empresas ativas em qualquer ambiente, conforme permissões, configurações e regras de negócio. Não condicionar a operação ao ambiente, ao identificador da empresa, a flags de homologação nem à execução de testes. Reservar geradores de exemplos e dados fictícios aos testes automatizados. Cadastro inicial do equipamento deve apresentar os dados básicos; a seção Especificações técnicas fica no detalhe com edição própria. Não transformar toda tabela em item do menu. Listas limpas, formulários abertos sob demanda, endereços/unidades gerenciados dentro do cadastro de cliente. Ativar a DEV-ATD na criação de cada empresa, com numeração contínua desde 1, editável com permissão antes do primeiro uso. Nas empresas ativadas, a ficha de Atendimento substitui os três destinos de gestão de solicitações, propostas e OS. Nessas fichas, concentrar a custódia em Recebimentos e devoluções e manter Certificados por execução e na central global. Preservar a navegação anterior nas empresas ainda sem conciliação. Abrir formulários complexos e operações de documentos, execução e certificados em páginas próprias com retorno à ficha; painel lateral/modal só para cadastros e ações curtas. Telas responsivas, loading visível para operações demoradas, evitar N+1 e ações duplicadas. Não criar dashboard de vencimentos avançado no MVP.

## Testes e entrega

1. Trabalhar em uma tarefa pequena e identificável, referenciar RN/CA aplicáveis.
2. Antes de implementar, localizar código existente e identificar impacto em migrations, policies e testes.
3. Escrever testes de sucesso e falha, especialmente acesso cruzado e transições proibidas. Usar MySQL para constraints/concorrência; não confiar só em SQLite.
4. Executar testes relevantes, Pint e build quando aplicável. Não afirmar que passou algo que não foi executado.
5. Resumir arquivos modificados, decisões, riscos, validações pendentes e comandos/resultados reais. Não iniciar outra tarefa sem solicitação.

Nunca rodar `migrate:fresh`, `db:wipe`, apagar dados, sobrescrever histórico, mudar infraestrutura ou alterar produção sem autorização explícita. Não adicionar dependências, módulos extras ou segredos desnecessários. Usar fixtures fictícias. Não assumir que os modelos de certificado, assinatura, escopo técnico ou laudos multiativo já foram homologados. Ver PV-01 a PV-12 do BRD.


## Padrão visual SEND para novas telas e alterações de frontend

Antes de desenhar ou revisar uma tela, identificar a tarefa principal e consultar a referência mais próxima na tabela abaixo. Aplicar o padrão ao escopo solicitado. Em ajustes visuais, preservar regras de negócio, permissões, valores padrão, validações e etapas de confirmação.

| Situação | Como apresentar | Referência no projeto |
|---|---|---|
| Mesmo registro em várias abas | Reutilizar um cabeçalho compacto com identificação, situação real e dados essenciais. Destacar o total quando relevante. Distinguir emissão, envio e aceite. | [Proposta emitida](resources/views/filament/service-cases/issued-proposal.blade.php) |
| Poucas opções exclusivas | Preferir cartões clicáveis com `ToggleButtons`, ícone, título curto e uma linha de apoio quando ajudar a distinguir as opções. | [Externo ou Laboratório](app/Filament/Support/ItemModes.php) · [Aprovada ou Recusada](app/Filament/Support/ProposalDecisionFields.php) |
| Opções que podem ser combinadas | Usar cartões com caixas de seleção visíveis. Explicar que é possível marcar mais de uma opção e exibir os campos de cada opção selecionada. | [E-mail e WhatsApp](resources/views/filament/service-cases/delivery.blade.php) · [Campos de envio](app/Filament/Resources/ProposalResource/Pages/SharesProposals.php) |
| Catálogo ou lista extensa | Usar seletor com seta visível e busca quando útil. Se a regra permitir digitação livre, indicar claramente que o usuário pode escolher ou digitar. | [Tipo de instalação](resources/views/filament/customers/location-type.blade.php) |
| Listas e históricos | Exibir um registro por linha, com identificação em destaque, dados complementares discretos e situação em texto. Recolher filtros pouco usados e indicar quantos estão ativos. | [Histórico de envios](resources/views/filament/proposals/history.blade.php) |

- **Hierarquia.** Agrupar campos relacionados em seções compactas, com títulos objetivos e espaçamento consistente. Manter à vista o que orienta a decisão. Recolher detalhes opcionais, como observações, e abrir a seção quando houver erro nela.
- **Seleção e cor.** Manter opções sem seleção em tom neutro. Usar o azul da SEND para seleção comum e reservar verde e vermelho para decisões como aprovação e recusa. Combinar cor com texto, ícone ou marca de seleção. Distinguir foco, seleção e indisponibilidade.
- **Ações.** Destacar uma ação principal por etapa, com verbo e resultado explícitos, como **Conferir envio** ou **Registrar aprovação**. Manter **Cancelar** neutro. Em formulários longos, usar barra fixa apenas quando houver espaço para manter campos, mensagens e controles focados visíveis.
- **Reuso.** Partir dos componentes do Filament e do [tema da aplicação](resources/css/filament/app/theme.css). Reaproveitar as variáveis `--send-*` e os estilos compartilhados, como `.send-choice` e `.send-form-actions`. Limitar estilos específicos à tela ou ao componente correspondente.
- **Revisão.** Conferir no navegador em desktop e celular, com teclado e foco visível. Verificar textos longos, estados vazio e de consulta, seleção, erros e carregamento conforme o fluxo. Empilhar controles quando faltar espaço. Usar as [capturas de Enviar e Resposta](docs/evidencias/DEV-ATD/README.md#envio-e-resposta-da-proposta) como referência visual e registrar a validação da alteração atual.

## E-mails institucionais para clientes

- Reutilizar [InstitutionalEmail](app/Services/Integrations/InstitutionalEmail.php) e o [modelo institucional](resources/views/mail/institutional.blade.php). Manter fundo claro, cartão branco responsivo de até 600 px, logotipo proporcional, nome da empresa em texto, título, mensagem, resumo quando útil, uma ação principal em azul e rodapé com os dados disponíveis. A mensagem deve funcionar com imagens bloqueadas.
- Usar o SMTP verificado e a identidade da própria empresa. Incorporar a miniatura autorizada por CID, sem publicar o arquivo. Em propostas, respeitar os dados congelados na emissão. Exibir o valor somente quando o texto autorizado pedir a variável correspondente.
- Gerar HTML no servidor com conteúdo escapado e manter a versão em texto simples. Preservar o texto aprovado, os links oficiais e as restrições de cada fluxo. O certificado continua no portal autenticado. O WhatsApp recebe somente texto.
- Para modelos editáveis, conferir a [prévia](resources/views/filament/messages/email.blade.php) no computador e no celular. Usar dados fictícios e botões sem destino nas amostras. A ação explícita de teste usa o modelo salvo e o e-mail do próprio operador. Validar com transporte simulado, incluindo ausência de logo, isolamento entre empresas e erros de envio.
- Ao alterar envios em fila, conferir qual processo atende a fila específica. Em desenvolvimento, preferir `queue:listen` para recarregar o código entre tarefas. Um `queue:work` persistente pode continuar usando classes antigas mesmo com a prévia atualizada. Verificar a [operação da fila de propostas](docs/evidencias/DEV-INT-02/README.md#operação) sem reenviar mensagens reais.

## Padrões obrigatórios de UX — Formulários e listagens

- Nunca apresentar formulários de cadastro ou edição permanentemente abertos junto às listagens.
- A listagem deve ser o estado padrão das telas de gerenciamento.
- Formulários simples devem ser apresentados em painéis laterais (slide-over/drawer), acionados explicitamente pelo usuário.
- Formulários complexos devem utilizar páginas dedicadas.
- Modais centrais devem ser reservados para confirmações e interações breves.
- Após salvar um formulário lateral, fechar o painel e atualizar a listagem, preservando os filtros e a pesquisa.
- Alertar sobre alterações não salvas antes de fechar formulários.
- Concentrar ações secundárias e destrutivas em menus de contexto.
- Manter endereços, unidades e instalações dentro do contexto do cadastro do cliente.
- Garantir feedback visual perceptível durante carregamentos e operações.
- Evitar modais sobrepostos e formulários aninhados desnecessariamente.
- Não transformar cada tabela do banco de dados em uma tela ou item de menu independente.
- Priorizar a experiência do usuário, a consistência visual e a redução da carga cognitiva.
- Utilizar preferencialmente os componentes nativos do Filament.

## Padrões obrigatórios de alertas e feedback visual

- Usar componentes nativos do Filament e Livewire, com a paleta da SEND. Não adicionar SweetAlert2 ou outras bibliotecas de alerta.
- Notificações de sucesso (verde) e informação (azul) duram 4 segundos. Erros (vermelho) permanecem até dispensar. Avisos (amarelo/âmbar) permanecem quando exigem atenção. Usar ícone semântico, título breve, mensagem objetiva e botão de fechar; no desktop, posicionar no canto superior direito, adaptando à largura do celular.
- Confirmações em modal central, com título e consequências específicos, Cancelar neutro, ação destrutiva ou revogação em vermelho e demais ações na cor primária. Usar processamento nativo e bloquear acionamentos duplicados enquanto a solicitação estiver em curso.
- Exibir erros de validação junto ao campo correspondente, inclusive em repetidores e formulários de ações. Preservar dados preenchidos em falhas recuperáveis; credenciais e tokens de autenticação mantêm as regras de não retenção.
- Falhas de operação ou transporte devem ter feedback persistente, com orientação de recuperação e registro técnico no servidor. Não exibir SQL, stack traces ou mensagens de exceção ao usuário. Não emitir notificações duplicadas nem anunciar sucesso antes de concluir a operação.
- Proibidos `alert()`, `confirm()`, `prompt()`, `wire:confirm` e equivalentes em toda a interface, inclusive quando disparados indiretamente pelo Filament ou Livewire. Usar notificações, mensagens junto ao campo e modais do Filament conforme o caso.
- Cancelar, seguir links, trocar de empresa ou sair pelo menu com alterações pendentes exige uma única confirmação no sistema. Nas páginas dedicadas, reutilizar `HasUnsavedDataChangesAlert` e o modal compartilhado `filament.components.discard-changes`. Em páginas personalizadas, chamar `rememberData()` após preencher e após salvar com sucesso. Não marcar falhas de validação como gravação.
- A única exceção é o aviso obrigatório de `beforeunload` ao fechar ou recarregar a aba ou navegar pelos controles do navegador com dados não salvos. Nunca depender dele para ações da interface. Verificar no navegador o fluxo sem alterações, a preservação ao continuar editando ou pressionar Escape e o descarte sem segundo aviso (UX-16).
- As páginas com modal de descarte devem ter uma única proteção de saída. A confirmação permanece válida durante toda a navegação, inclusive quando o histórico ou a rede demora. Evitar temporizadores para reativar o aviso depois de confirmar. Manter o teste de navegação lenta no navegador.
- Centralizar defaults e reaproveitar componentes nativos, validando notificações, confirmações, mensagens de validação e falhas nas telas reais com testes automatizados. Verificar desktop, mobile e navegação por teclado.
