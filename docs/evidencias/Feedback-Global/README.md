# Padronização global de alertas e feedback visual

**Data:** 17/12/2026. **Situação:** implementada, aguardando homologação da revisão anterior à DEV-011.

Escopo UX-11, UX-15 e UX-16, com aplicação aos painéis Filament empresarial e SaaS, às configurações, aos clientes, aos tipos técnicos e à demonstração.

## Implementação

- Configuração nativa em `AppServiceProvider`: notificações semânticas com cor de fundo e ícone correspondente; sucesso e informação por 4 segundos; erro e aviso de atenção persistentes. Um aviso informativo pode definir duração explícita. Posicionamento superior direito, fechamento manual e pausa nativa quando há foco ou interação.
- Confirmações centralizadas nos dois eixos e adaptadas ao celular. Cor primária para ações comuns e vermelho para remoção, desativação ou revogação de acesso. Cancelar neutro, foco inicial no Cancelar, descrição das consequências, indicador de processamento e botão de confirmação desabilitado pela diretiva nativa do Livewire enquanto a operação está em curso.
- Validação nativa no servidor com erros vinculados ao estado de cada formulário. Atributo `novalidate` nos formulários Livewire, para que a validação seja apresentada pelos campos Filament. Mapeamento reutilizado de erros de domínio nos modais de administração, empresa e logotipo. A tela de convite mantém o e-mail preenchido e exibe erros junto aos campos, conforme a segurança de não refletir/armazenar a senha ou o token.
- Falhas de requisição usam callout nativo Filament persistente, com fechamento por teclado e mensagens apropriadas para sessão expirada, acesso indisponível, excesso de tentativas e falha de conexão/operação. A interceptação Livewire impede a apresentação do modal técnico e a duplicação com o feedback nativo de transporte. As respostas HTTP de erro do painel são sanitizadas mesmo com debug local, preservando o status HTTP e o relatório técnico do servidor.
- A página **Homologação visual → Estados da interface** exibe quatro notificações, confirmações comum e destrutiva, validação de campos, estados vazios e recuperação. A revisão de UX-16 abaixo detalha a proteção de alterações não salvas em páginas dedicadas.
- Regras registradas em `AGENTS.md` e `docs/ux/Mapa_Telas_Navegacao_MVP.md`. Nenhuma dependência adicional.

## Validação

| Verificação | Resultado |
|---|---|
| PHP Herd 8.5.1, Composer validate --strict e check-platform-reqs --lock | Aprovados |
| Suíte integral com MySQL, Chromium e Redis reais | 121 testes, 887 asserções aprovadas |
| Regressão final de feedback e convites | 15 testes, 148 asserções aprovadas |
| Laravel Pint --test | Aprovado |
| npm run build | Aprovado |
| git diff --check | Aprovado |

Os seis testes de feedback verificam o contrato das notificações e cores de confirmação, a apresentação da demonstração e preservação de valores inválidos, o mapeamento de erros de domínio nos campos de empresa e administração, a sanitização das falhas HTTP mesmo com debug ativo e a validação de convite sem reflexão de credenciais.

A validação foi executada sobre uma cópia isolada do índice Git deste ajuste, preservando as alterações concorrentes de cadastro de equipamentos observadas no workspace. A primeira execução integral coincidiu com alterações de DDL e outra execução na base compartilhada send_test, provocando cinco falhas de lock/definição de tabela. Repetição integral aprovada. O build também foi executado no workspace habitual.

## Evidências de desktop, mobile e teclado

Capturas reais em Chromium no Filament, com PHP Herd. Desktop 1440 × 1000 e mobile 390 × 844, sem overflow horizontal do documento. Notificações com 384 px no desktop e 358 px no mobile; duração efetiva de sucesso/informação e persistência de aviso/erro conferidas. Modal com foco inicial em Cancelar, Tab para confirmação, Escape para fechar e Enter para acionar. O botão de remoção ficou desabilitado com spinner durante a gravação simulada. Erros apareceram junto ao campo e conservaram o nome digitado. Uma resposta HTTP 500 simulada apresentou a mensagem persistente, preservou o formulário, ocultou o conteúdo técnico de teste e permitiu fechar o callout pelo teclado.

| Estado | Desktop | Mobile |
|---|---|---|
| Página de demonstração | [Desktop](desktop-estados.png) | [Mobile](mobile-estados.png) |
| Notificações | [Desktop](desktop-notificacoes.png) | [Mobile](mobile-notificacoes.png) |
| Confirmação comum | [Desktop](desktop-confirmacao.png) | [Mobile](mobile-confirmacao.png) |
| Confirmação destrutiva | [Desktop](desktop-destrutiva.png) | [Mobile](mobile-destrutiva.png) |
| Processamento | [Desktop](desktop-processamento.png) | [Mobile](mobile-processamento.png) |
| Validação | [Desktop](desktop-validacao.png) | [Mobile](mobile-validacao.png) |
| Falha de transporte | [Desktop](desktop-falha.png) | [Mobile](mobile-falha.png) |

Tenant fictício das capturas: `ui-preview-feedback-lw8ademf`. Conta temporária desativada, credencial descartada e servidor temporário encerrado.

Homologação interativa no Atlas existente: http://send.test/app/ui-preview-atlas/preview/estados

DEV-011 permanece sujeita à aprovação deste ajuste.

## Revisão UX-16 — descarte de alterações

Ao clicar em **Cancelar**, o Filament podia voltar pelo histórico e disparar o aviso de saída da aba. Agora a página confirma o descarte no [modal do sistema](../../ux/Mapa_Telas_Navegacao_MVP.md#padronização-global-de-alertas-e-feedback-visual). O aviso do navegador fica reservado às saídas que a aplicação não controla.

Capturas do cadastro de cliente no Chrome com dados fictícios do ambiente de testes, em [desktop, 1440 × 844](desktop-descarte.png) e [celular emulado, 390 × 844](mobile-descarte.png).

Para verificar em **Homologação visual → Formulário completo** após mudanças no Filament ou no Livewire, siga este roteiro.

1. Abra o formulário e cancele sem editar. A navegação deve ocorrer sem aviso.
2. Altere o título e clique em **Cancelar**. O foco deve começar em **Continuar editando**. Pressione Escape e verifique se o título foi preservado e o foco voltou ao botão.
3. Tente salvar sem descrição. Corrija a descrição e salve. O erro de validação deve manter a proteção ativa até a gravação bem-sucedida.
4. Altere novamente o título e siga um link do menu. Use Tab e Enter para **Descartar e sair**. Verifique se a página de destino abriu sem outro aviso.

O teste `BrowserDialogsTest` procura chamadas diretas proibidas e `FeedbackTest` verifica a integração do modal nas páginas protegidas. O roteiro no navegador também cobre avisos disparados indiretamente pelas bibliotecas.

### Correção do aviso duplicado após confirmar o descarte

A navegação lenta podia reativar o aviso após um segundo. A revisão centraliza a proteção de saída nas páginas com modal de descarte e mantém a confirmação válida durante a navegação, sem temporizador. O teste `test_discard_confirmation_remains_valid_during_slow_browser_navigation` usa Chrome e os recursos reais do Filament para reproduzir um atraso de 1,6 segundo no link de Cancelar e na volta pelo histórico. Verifica desktop e celular emulado, preservação do formulário com Escape, aviso ao recarregar uma página com alterações e saída confirmada sem segundo diálogo.
