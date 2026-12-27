# Avisos no menu Configurações

Verificação local em 26/12/2026 com dados fictícios. RF-01, RF-05, RF-INT-01, RN-INT-01/02 e RN-PRO-004/005. [Comportamento no menu](../../ux/Mapa_Telas_Navegacao_MVP.md#11-configurações-e-administração) · [Roteiro de homologação](../../planejamento/homologacao.md)

## Como interpretar os avisos

Ao abrir **Configurações**, o grupo mostra os avisos junto aos itens. Com o grupo recolhido, aparece apenas o mais importante. A ordem de prioridade é falha, atenção e informação. Cada ícone tem descrição acessível. A dica aparece ao passar o ponteiro ou levar o foco do teclado ao item. A orientação também fica na página correspondente.

| Item | Quando aparece | Como resolver |
|---|---|---|
| Padrões da proposta | Informação azul quando os dois textos opcionais estão em branco | Salvar pelo menos um texto ou continuar sem padrões. A emissão ainda exige as duas condições na proposta. |
| Comunicações | Triângulo âmbar quando nenhum canal está habilitado | Para enviar pelo sistema, configurar ou habilitar um canal em Integrações. |
| Comunicações | Triângulo âmbar quando há canal habilitado sem teste válido | Testar o canal indicado. |
| Comunicações | Ícone vermelho em caso de falha no último teste de um canal habilitado | Conferir a orientação do canal e testar novamente. |

Um canal verificado basta quando o outro está ausente ou desativado. As alterações de configuração e os resultados dos testes atualizam os avisos na página e no menu. Não há aviso de conclusão. A fila de envios continua com sinal próprio dentro de Integrações.

## Acesso e leitura

O [menu](../../../app/Providers/Filament/AppPanelProvider.php) consulta os [avisos da empresa ativa](../../../app/Filament/Support/SettingsNotices.php). A permissão existente é `company.manage`, da categoria **Configurações da empresa**. Quem dispõe apenas de `message_templates.manage` mantém o acesso aos modelos sem ver o estado dos canais. A consulta lê os padrões e os metadados de verificação, sem carregar credenciais de integração. A reutilização desses dados limita-se à requisição, ao vínculo, à empresa e ao perfil ativo. Sem novas permissões, migrações ou mudanças nos modelos de numeração e equipe.

## Evidências do navegador

| Tela | Computador | Celular |
|---|---|---|
| Grupo recolhido | [1440 px](configuracoes-recolhidas-1440.png) | [390 px](configuracoes-recolhidas-390.png) |
| Itens do menu | [1440 px](configuracoes-abertas-1440.png) | [390 px](configuracoes-abertas-390.png) |
| Dica com foco do teclado | [1440 px](configuracoes-dica-1440.png) | [390 px](configuracoes-dica-390.png) |
| Teste de e-mail pendente | [1440 px](integracoes-1440.png) | [390 px](integracoes-390.png) |

## Verificação local

PHP 8.5.1, MySQL de teste e Chrome. As capturas usam `SEND_THEME_SCREENSHOTS` e `SEND_INTEGRATION_SCREENSHOTS` apontando para a pasta de saída. O caminho local do navegador foi informado por `PDF_CHROME_PATH`. O teste de integração usa transporte simulado sem enviar mensagens reais.

```sh
npm run build
vendor/bin/pint --test app/Filament/Pages/ProposalDefaults.php app/Filament/Pages/IntegrationSettings.php app/Providers/Filament/AppPanelProvider.php app/Filament/Support/SettingsNotices.php tests/Feature/Filament/{FeedbackTest,ShellAccessTest,SettingsNoticesTest}.php tests/Feature/Integrations/IntegrationSettingsTest.php
php -d memory_limit=512M vendor/bin/phpunit tests/Feature/Filament/SettingsNoticesTest.php tests/Feature/Filament/ShellAccessTest.php tests/Feature/Integrations/IntegrationSettingsTest.php tests/Feature/Filament/FeedbackTest.php tests/Unit/PermissionGroupsTest.php tests/Feature/Authorization/ActingModeTest.php
```

Resultado de 26/12/2026 — build e Pint aprovados. A suíte selecionada passou em 60 testes com 910 asserções. Na navegação por teclado, Escape dispensa a dica mantendo o foco no item. Sem dica aberta, Escape fecha a barra lateral no celular. A validação pelo piloto segue pendente.
