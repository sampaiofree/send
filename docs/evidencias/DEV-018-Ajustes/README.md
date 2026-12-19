# DEV-018 — Ajuste visual de próximas intervenções

Homologação aprovada em 18/12/2026. A seção do equipamento concentra as informações essenciais para consulta de prazos. O painel lateral apresenta o histórico quando solicitado.

## Roteiro

1. Abrir [o equipamento PRA-401](http://send.test/app/ui-preview-atlas/assets/54).
2. Conferir as duas linhas de serviço, com última ocorrência, próxima intervenção em destaque e situação.
3. Filtrar por vencido ou a vencer.
4. Selecionar Histórico em um serviço e conferir as ocorrências, origem, periodicidade, observações e o atalho para a execução.
5. Fechar o painel com Escape ou Fechar e conferir que o filtro permanece aplicado.

## Evidências

Capturas do Chrome local em desktop (1440 × 1000) e celular (390 × 844).

| Tela | Desktop | Celular |
|---|---|---|
| Próximas intervenções | [Lista](desktop-lista.png) | [Lista](mobile-lista.png) |
| Filtro de prazo | [Filtro](desktop-filtro.png) | [Filtro](mobile-filtro.png) |
| Painel de histórico | [Histórico](desktop-historico.png) | [Histórico](mobile-historico.png) |

O navegador verificou ausência de rolagem horizontal, abertura do painel do serviço selecionado, preservação do filtro ao fechar por Escape e ausência de alertas nativos ou erros JavaScript. A conta temporária foi desativada ao término.

## Verificações

- Testes específicos de próxima intervenção, acesso e abertura do painel — 3 testes e 38 asserções aprovadas.
- Regressão completa no PHP 8.5, MySQL, Chrome e Redis — 199 testes, 2.154 asserções aprovadas.
- Pint, build Vite e verificação de whitespace aprovados.
- A apresentação reutiliza a consulta e as permissões existentes. Nenhuma migration foi necessária.
