# DEV-016 — Execução por equipamento e serviço

Homologação aprovada em 18/12/2026. DEV-017 autorizada. RF-07/08, RN-ATV-006, RN-OS-007/008, RN-EXE-001–007/009/011, RN-DIV-001–005 e CT-06/07/09.

## Roteiro para homologação

1. Abrir [DEMO-OS-00301](http://send.test/app/ui-preview-atlas/work-orders/12?tab=executions) no Atlas fictício.
2. Conferir Manômetro A executado, Manômetro B em execução e Manômetro C pendente no laboratório. Abrir a execução do A e conferir serviço, técnico, datas, registro técnico e anexos.
3. Registrar a execução do C a partir do item planejado. Modalidade, equipamento e serviço são preenchidos a partir da revisão liberada.
4. Usar Adicionar equipamento ou serviço para uma ocorrência extra. Selecionar ou cadastrar um equipamento. Informar justificativa para as diferenças. O planejamento original permanece preservado.
5. Conferir a diferença pendente de avaliação do manômetro adicional e a possibilidade de registrar novas versões técnicas e anexos.
6. Verificar a edição autorizada de especificações permanentes e o retorno ao registro de execução. A repetição de um serviço cria uma nova ocorrência.

## Conferência visual

Capturas reais do Chrome local em desktop (1440 × 1000) e celular (390 × 844), com usuário temporário restrito ao ambiente de demonstração, desativado ao final. Foram verificadas a largura do viewport, a navegação entre itens, o retorno do formulário, Escape e descarte sem aviso nativo duplicado.

| Tela | Desktop | Celular |
|---|---|---|
| Lista individual de execuções | [Central](desktop-central.png) | [Central](mobile-central.png) |
| Serviço realizado | [Detalhe](desktop-detalhe.png) | [Detalhe](mobile-detalhe.png) |
| Equipamento adicional | [Adicional](desktop-adicional.png) | [Adicional](mobile-adicional.png) |
| Item previsto no laboratório | [Formulário](desktop-laboratorio.png) | [Formulário](mobile-laboratorio.png) |
| Registrar novo equipamento ou serviço | [Formulário](desktop-novo.png) | [Formulário](mobile-novo.png) |

## Verificações

- PHP 8.5.1, extensões, Composer e plataforma do lockfile verificados.
- Migration incremental 000025 aplicada em MySQL 8.4 nas bases locais de desenvolvimento e testes. Durante a primeira tentativa de teste, nomes de algumas FKs excederam o limite do MySQL. Os nomes foram corrigidos e as tabelas recém-criadas e vazias da migration incompleta foram recuperadas no banco exclusivo de testes.
- Testes de identificação genérica, substituição, adicional, ausência, idempotência, repetição, versionamento, isolamento, registro de equipamento em contexto e anexos privados. Verificação da proteção de saída no navegador.
- `PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" php -d memory_limit=512M vendor/bin/phpunit tests/Feature/Executions` — 11 testes, 111 asserções aprovadas.
- `PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" PDF_TEST_REDIS=true php -d memory_limit=512M vendor/bin/phpunit` — 190 testes, 2.042 asserções aprovadas.
- Pint, build Vite e verificação de whitespace aprovados.

## Ajuste de homologação — execução única

Aprovada a simplificação do fluxo. O comando **Registrar execução** permite selecionar equipamento e serviço, modalidade, técnico, local e datas reais. O registro manual de atendimento, seu seletor e sua listagem foram retirados da interface. A estrutura interna é preenchida automaticamente junto a cada ocorrência. A permissão de atribuição continua necessária para registrar trabalho em nome de outro técnico. Os contextos históricos e os vínculos de execução existentes permanecem preservados. O filtro Minhas OS considera o responsável da OS e os serviços atribuídos ao técnico.

As capturas acima foram renovadas para refletir o fluxo simplificado e conferidas no Chrome em desktop e celular. Os testes específicos passaram com 11 testes e 123 asserções. A regressão completa com PHP 8.5, MySQL, Chrome e Redis passou com 190 testes e 2.052 asserções. Pint e build aprovados. Nenhuma migration adicional foi necessária.

## Limites

A etapa registra os fatos por equipamento e serviço. A análise e resolução de divergências, custódia física, próxima intervenção, certificados, aprovação e encerramento da OS seguem os respectivos tickets. A gravabilidade permanece restrita à demonstração local autorizada conforme G02/G03.
