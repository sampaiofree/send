# DEV-036 — Portal completo

Referências RF-13, CA-02/09, RN-POR-001–007, POR-03/05/06.

O [portal de demonstração Atlas](http://send.test/portal/ui-preview-atlas) oferece documentos vigentes, histórico de substituições/cancelamentos, detalhe da revisão, busca por número, TAG, série, OS, unidade/endereço e prazo registrado. A consulta de equipamentos mostra identificação, localização e prazos por serviço, distinguindo ausência de confirmação e cancelamento. Os PDFs históricos continuam restritos ao acesso interno autorizado (PV-07). A identidade e o vínculo são reavaliados em cada consulta, sem aceitar os identificadores de proprietário enviados pelo navegador. A conta apresenta a identificação do acesso. A recuperação global de senha aguarda entrega segura de e-mail (G05).

Cenário independente de demonstração `portal.homologacao@send.test`, cliente fictício, com PORTAL-001 (revisões substituída/vigente), PORTAL-002 (vigente) e PORTAL-003 (cancelado). A conta de demonstração anterior foi preservada.

Conferência Chrome/Herd concluída em desktop e mobile. [Documentos](01-certificados.png), [filtro](02-filtro.png), [histórico](03-historico.png), [detalhe](04-detalhe-historico.png), [equipamentos](05-equipamentos.png), [cancelamento](06-equipamento-cancelado.png), [mobile documentos](07-mobile-documentos.png) e [mobile equipamento](08-mobile-equipamento.png). Testes integrados exercitam filtros, consulta, situação, isolamento por cliente/empresa e revogação. A primeira regressão integral identificou três erros causados por uma referência obsoleta na extração da cronologia. O cálculo compartilhado foi corrigido e os seis testes afetados/integrados passaram com 234 asserções na DEV-037.
