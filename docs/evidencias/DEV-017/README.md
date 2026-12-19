# DEV-017 — Recebimento e custódia de equipamentos

Homologação aprovada em 18/12/2026. DEV-018 autorizada. REC-01, RF-06/07, RN-ATV-006, RN-OS-002, RN-EXE-005, CA-05 e CT-08.

## Roteiro de homologação

1. Abrir [Recebimento de equipamentos](http://send.test/app/ui-preview-atlas/equipment-receipts?filters%5Bwork_order_id%5D%5Bvalue%5D=13) na empresa fictícia Atlas. O filtro seleciona a OS de rascunho da demonstração.
2. Conferir os quatro equipamentos de exemplo. REC-301 está recebido, REC-302 conferido, REC-303 liberado para devolução e REC-304 devolvido.
3. Abrir [a OS em rascunho](http://send.test/app/ui-preview-atlas/work-orders/13). Verificar o atalho Recebimento, o estado de rascunho e a ausência de numeração.
4. Usar Registrar recebimento. Escolher a OS e os equipamentos, com cadastro rápido quando necessário. Informar data real, pessoa de contato, condição e evidência opcional.
5. Usar o menu de ações de um equipamento para conferir a condição, liberar para devolução ou devolver conforme a situação. Abrir Histórico para verificar os eventos, autores, datas, identificação e evidências.
6. Conferir a situação da custódia em uma execução individual de laboratório. A execução em campo continua disponível quando não há recebimento físico.

O recebimento pode ocorrer antes da identificação dos serviços, da proposta e da liberação da OS. Cada equipamento mantém seu próprio histórico, inclusive quando recebido em grupo. A liberação para devolução é um estado de custódia. As autorizações comerciais e técnicas da OS permanecem independentes.

## Conferência visual

Capturas reais do Chrome local em desktop (1440 × 1000) e celular (390 × 844). O teste verificou a largura da interface, a abertura pelo atalho da OS, os painéis de recebimento e cadastro, o histórico individual e a confirmação de descarte. Escape preservou os dados ao continuar editando. O descarte confirmado fechou os painéis sem alerta nativo duplicado. A conta temporária de validação foi desativada ao final.

| Tela | Desktop | Celular |
|---|---|---|
| OS em rascunho | [OS](desktop-os-rascunho.png) | [OS](mobile-os-rascunho.png) |
| Lista de custódia | [Lista](desktop-listagem.png) | [Lista](mobile-listagem.png) |
| Registrar recebimento | [Recebimento](desktop-recebimento.png) | [Recebimento](mobile-recebimento.png) |
| Cadastro rápido | [Cadastro](desktop-cadastro.png) | [Cadastro](mobile-cadastro.png) |
| Confirmação de descarte | [Confirmação](desktop-descarte.png) | [Confirmação](mobile-descarte.png) |
| Histórico individual | [Histórico](desktop-historico.png) | [Histórico](mobile-historico.png) |

## Validações

- PHP 8.5.1, extensões, Composer e requisitos de plataforma do lockfile verificados.
- Migration incremental 000026 aplicada às bases locais de desenvolvimento e testes com MySQL 8.4.
- Testes de recebimento antecipado, lote, repetição de submissão, cronologia, transições, isolamento, permissões, imutabilidade, cadastro no contexto, evidência privada e vinculação à execução individual.
- `PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" PDF_TEST_REDIS=true php -d memory_limit=512M vendor/bin/phpunit` — 196 testes, 2.113 asserções aprovadas.
- `vendor/bin/pint --test`, `npm run build` e `git diff --check` aprovados.

## Limites

G02/G03 permanecem pendentes. Os registros são habilitados em testes e demonstrações locais autorizadas. A conciliação, intervenção futura, certificados e encerramento seguem as etapas previstas no planejamento. A DEV-018 foi autorizada na homologação de 18/12/2026.
