# DEV-018 — Próxima intervenção

Homologação aprovada em 18/12/2026. RF-12, CA-11, RN-VEN-001–008 e parcelas operacionais de CT-20/21.

## Roteiro de homologação

1. Abrir [o equipamento PRA-401](http://send.test/app/ui-preview-atlas/assets/54) na empresa fictícia Atlas.
2. Na seção Próximas intervenções, verificar a calibração de pressão com previsão para 18/10/2026 e a inspeção de instrumentos com previsão para 18/05/2027. Os serviços possuem datas distintas.
3. Filtrar as previsões por prazo, abrir o histórico de ocorrências e acessar a execução correspondente.
4. Abrir [a execução da inspeção](http://send.test/app/ui-preview-atlas/work-orders/14/itens-execucao/5) e conferir data prevista, origem e periodicidade. Os dados podem ser deixados sem data prevista.
5. Abrir as versões do registro técnico. A periodicidade original da inspeção era de três meses, com previsão para 18/02/2027. A nova definição de seis meses preserva a versão anterior e o motivo da alteração.
6. Testar outra previsão na demonstração. Quando a data real, a data prevista e a periodicidade não forem coerentes, o formulário solicita justificativa. Uma mudança da definição existente exige motivo para nova versão.

A data futura é opcional e a data real do serviço é preservada no registro da definição. O sistema consulta o último serviço pela data real, sinalizando situações ambíguas ou pendentes. A confirmação documental e técnica seguirá as etapas de aprovação previstas, com origem confirmada e histórico relacional da seção 12 da modelagem.

## Conferência visual

Capturas reais do Chrome local em desktop (1440 × 1000) e celular (390 × 844). Verificados os detalhes do equipamento e da execução, o filtro de prazo, as versões do registro técnico e a largura da interface. Conta temporária restrita à demonstração, desativada ao término.

| Tela | Desktop | Celular |
|---|---|---|
| Próximas intervenções no equipamento | [Equipamento](desktop-equipamento.png) | [Equipamento](mobile-equipamento.png) |
| Filtro de previsões vencidas | [Filtro](desktop-filtro.png) | [Filtro](mobile-filtro.png) |
| Formulário de execução | [Execução](desktop-execucao.png) | [Execução](mobile-execucao.png) |
| Versões do registro técnico | [Histórico](desktop-historico.png) | [Histórico](mobile-historico.png) |

## Validações

- PHP 8.5.1, extensões, Composer e requisitos de plataforma do lockfile verificados.
- A estrutura versionada de registros técnicos e o índice por equipamento, serviço e data real foram reaproveitados. Nenhuma migration adicional foi necessária.
- Testes de prazo opcional, coexistência de serviços, revisão da definição, data real em vez de ordem do lançamento, ausência e empate, divergência de periodicidade, propriedade do tenant e interface.
- `php -d memory_limit=512M vendor/bin/phpunit tests/Feature/Executions/ExecutionItemTest.php --filter next_intervention` — 3 testes, 33 asserções aprovadas.
- `PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" PDF_TEST_REDIS=true php -d memory_limit=512M vendor/bin/phpunit` — 199 testes, 2.148 asserções aprovadas.
- Pint, build Vite e verificação de whitespace aprovados.

## Ajuste visual aprovado

A consulta no equipamento foi simplificada em uma linha por serviço com as datas principais e a ação Histórico em painel lateral. Confira as [capturas atualizadas e roteiro do ajuste](../DEV-018-Ajustes/README.md).

## Limites

A DEV-018 registra a previsão e seu histórico técnico. A geração de prazos confirmados por revisão publicada ou registro técnico aprovado, o tratamento de cancelamentos e a política definitiva de PV-08/G05 dependem das etapas documentais e de homologação previstas. Os cenários de CT-20/21 relativos à publicação, autenticidade e revisão documental serão completados nessas etapas. G02/G03 permanecem pendentes. DEV-019 autorizada em 18/12/2026.

## Periodicidade do serviço e confirmação na execução

**23/12/2026 · RF-04, RF-07, RF-12, CA-11, RN-VEN-001 a RN-VEN-008.** Verificação local em PHP 8.5.1, MySQL 8.4 e Chrome. O aceite de 18/12 se refere à entrega anterior.

1. Em **Configurações → Catálogo de serviços**, abrir um serviço e ativar **Possui periodicidade**. Informar período, unidade e origem em **Periodicidade e próxima intervenção**. O mesmo formulário atende o cadastro rápido.
2. Registrar uma execução com equipamento identificado e marcar o item como **Executado**. Conferir a data sugerida a partir da realização efetiva. Para seis meses após 31/08/2026, esperar 28/02/2027. Um serviço sem padrão aceita data manual ou ausência de prazo.
3. Ajustar a data e justificar uma divergência. Conferir a indicação **Confirmado na execução** no equipamento se o serviço dispensa documento. Uma alteração em registro técnico existente exige motivo. **Limpar prazo** mantém o histórico e retira a data da consulta atual.
4. Alterar o período no catálogo e conferir que uma execução já iniciada preserva a configuração anterior. Em um serviço que exige certificado ou laudo, conferir a previsão herdada no rascunho e a confirmação apenas com publicação vigente.
5. Verificar que o portal continua vinculado à documentação publicada. As previsões e confirmações técnicas internas não ampliam o acesso do cliente.

### Verificações locais

O [catálogo](../../../tests/Feature/Services/ServiceCatalogTest.php), a [execução](../../../tests/Feature/Executions/ExecutionItemTest.php), os [certificados e o portal](../../../tests/Feature/Certificates/CertificateDraftTest.php) e as [categorias de permissão](../../../tests/Unit/PermissionGroupsTest.php) tiveram 36 testes distintos aprovados em rodadas dirigidas. Houve repetições entre as seleções.

- Catálogo, grupos e regras de prazo, 17 testes e 243 asserções. A conferência do campo no painel usa o formulário montado do Filament.
- Formulários e fluxo da execução, 7 testes e 125 asserções.
- Documento, portal, repetição dos formulários e descarte de alterações no navegador, 11 testes e 382 asserções.
- Correção autorizada da data real, histórico, acesso e integridade referencial, 7 testes e 87 asserções.

`composer validate`, `composer check-platform-reqs --lock`, `vendor/bin/pint --test` nos PHP alterados, `npm run build` e `git diff --check` passaram. As [migrações 000105 e 000106](../../engenharia/schema.md#periodicidade-e-confirmação-de-prazos--23122026) foram aplicadas em desenvolvimento, sem preenchimento retroativo. Não houve implantação nem regressão integral.
