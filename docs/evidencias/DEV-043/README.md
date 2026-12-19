# DEV-043 — Roteiro de homologação consolidada

Ambiente de demonstração local Atlas Metrologia, com equipamentos, clientes e documentos fictícios. O objetivo desta etapa é obter os aceites do responsável técnico e dos usuários-chave. A validação automatizada DEV-041 e a operação local DEV-042 estão documentadas nos relatórios correspondentes. Os usuários podem testar no ambiente fictício a experiência completa.

## Acessos preparados

| Perfil | Endereço e conta de demonstração |
|---|---|
| Administrador empresarial local (todos os módulos) | [Painel Atlas](http://send.test/app/ui-preview-atlas), `homologacao.interno@send.test` |
| Conferência, aprovação e publicação | [Fila de certificados](http://send.test/app/ui-preview-atlas/certificates), `homologacao.tecnica@send.test` |
| Cliente | [Portal Atlas](http://send.test/portal/ui-preview-atlas/login), `portal.homologacao@send.test` |

As credenciais fictícias foram preparadas para entrega direta ao solicitante. O responsável técnico de demonstração possui concessões específicas para os dois serviços utilizados pelos cenários documentais, nas duas classificações, apenas para testes locais. Atribuições e procedimentos oficiais dependem da homologação real. É possível testar a troca de senha na conta. A identidade interna e o portal utilizam guard e permissões próprios.

## Roteiro sugerido de aceitação

| Fluxo | Verificar e registrar aceite |
|---|---|
| Comercial | [Propostas](http://send.test/app/ui-preview-atlas/proposals). Criar proposta de instrumentos genéricos, gerar PDF, registrar decisão e verificar uma OS por proposta, preservando revisão e aceite anteriores. Testar alteração de preço e de planejamento. |
| Operacional | [Ordens de serviço](http://send.test/app/ui-preview-atlas/work-orders), [OS 33](http://send.test/app/ui-preview-atlas/work-orders/33), [recebimentos](http://send.test/app/ui-preview-atlas/equipment-receipts). Cadastrar equipamento, registrar recepção em OS rascunho, liberar e registrar execução em laboratório e campo. Identificar adicional/substituição/ausente, conciliar e revisar planejamento mediante autorização. Verificar encerramento e pendências individuais. |
| Equipamentos e prazos | [Cadastro](http://send.test/app/ui-preview-atlas/assets). Abrir equipamento, editar dados básicos/especificações independentemente, consultar intervenções, período e situações por serviço. Verificar prazo novo, indefinido e cancelamento. |
| Modelos nativos | [Não acreditado](http://send.test/app/ui-preview-atlas/certificates/6/revisions/1/edit), [acreditado preservado](http://send.test/app/ui-preview-atlas/certificates/7/revisions/0/edit), [evidências PDF](../DEV-032/README.md). Conferir todos os campos e layouts, SI, padrões, resultados manuais, rastreabilidade, unidades, arredondamento e textos com responsáveis do laboratório. |
| PDF externo | [Importado em elaboração](http://send.test/app/ui-preview-atlas/certificates/8/revisions/0/edit), [evidências](../DEV-033/README.md). Preparar identidade, baixar PNG do QR para o PDF externo, importar original e confirmar correspondência. Verificar que documento assinado/incompatível fica pendente de tratamento autorizado. |
| Técnico | Usar administrador para preparar/submeter e a conta de conferência/aprovação para validar/publicar no ambiente fictício. Conferir o conteúdo exato, autorizações vigentes, estados, erros, devolução, revisão e publicação individual. |
| Histórico/QR | [QR vigente](http://send.test/certificate-verification/74ee6ea1-5a86-4587-bdc8-cb370ae58943), [QR substituído](http://send.test/certificate-verification/18a3a315-bdb4-46dc-8fe2-8db4aedfbc5e), [QR cancelado](http://send.test/certificate-verification/dabe8d5c-961e-4369-87d1-326d9e8a4918). Conferir correspondência exata, histórico somente leitura, preservação do PDF e ausência de download público. |
| Portal | Entrar com a conta cliente. [Equipamentos](http://send.test/portal/ui-preview-atlas/assets), [histórico](http://send.test/portal/ui-preview-atlas?view=history). PORTAL-001 possui revisão substituída e vigente; PORTAL-002 tem prazo de demonstração definido; PORTAL-003 possui certificado cancelado. Filtrar, baixar PDF e ZIP dos vigentes, consultar pendência, cancelar um acesso de teste e confirmar isolamento. |
| Administração | [Equipe](http://send.test/app/ui-preview-atlas/settings/users), [empresa](http://send.test/app/ui-preview-atlas/settings/company), [numeração](http://send.test/app/ui-preview-atlas/settings/numbering), [auditoria](http://send.test/app/ui-preview-atlas/settings/audit). Criar convite de teste, ativar, atribuir/revogar papel, conceder/revogar autorização técnica e conferir auditoria. Verificar contraste, mensagens, foco, teclado, desktop e mobile. |

## Pendências para validação oficial

| Gate | Decisão e insumo |
|---|---|
| G02 / PV-09 | Séries e contadores reais de proposta, OS, certificado, reinício anual e política de reclassificação. |
| G03 / PV-01–03 | Autorização em campo, evidências aceitas, bloqueios, conclusão/reabertura de OS, escopo e competência de signatário, separação de responsabilidades quando aplicável. |
| G04 / PV-04/05 | Homologação dos dois modelos de manômetro, campos obrigatórios, unidades, textos e marcas; procedimento de assinatura, QR, arquivos históricos e PDFs externos já assinados. |
| G05 / PV-06–08 | Metadados públicos e tenant desativado; política de histórico no portal; indicação de prazos ambíguos/cancelados. Recuperação segura de senha e entrega de convites por e-mail no destino. |
| G06 / PV-10 | Validar política comercial definitiva, aceite tardio, saldo, múltiplas OS se aplicável. A homologação local adota uma proposta para uma OS e múltiplas visitas conforme decisão do piloto. |
| G07 / PV-11/12 | Retenção, migração histórica, identidade, domínio, direitos SaaS, autorização de staging externo, PHP/FPM/workers, scheduler, logs e TLS, backup externo e restauração comprovada. [Relatório DEV-042](../DEV-042/README.md). |

Para cada fluxo, registrar responsável, data, estado (aprovado, ajuste necessário ou pendente), observações, evidência e vínculo à regra aplicável. A homologação visual/funcional e a aprovação técnica real ainda precisam ocorrer. DEV-044/045 dependem dos gate e autorizações aplicáveis.

## Evidências das etapas

[032 Modelos nativos](../DEV-032/README.md) · [033 PDF externo](../DEV-033/README.md) · [034 Revisões](../DEV-034/README.md) · [035 Cancelamento](../DEV-035/README.md) · [036 Portal](../DEV-036/README.md) · [037 ZIP](../DEV-037/README.md) · [038 Prazos](../DEV-038/README.md) · [039 Auditoria](../DEV-039/README.md) · [040 Revisão transversal](../DEV-040/README.md) · [041 Segurança](../DEV-041/README.md) · [042 Performance e operação](../DEV-042/README.md).

## Verificação técnica dos acessos

Chrome/Herd confirmou os três logins de demonstração. A conta administrativa abriu empresa, equipe, numeração, auditoria e certificado importado. A conta técnica apresentou fila de aprovação conforme serviço/classificação concedidos, acesso à lista de certificados e menu restrito. A conta cliente apresentou documentos vigentes e a tela de conta. Evidências: [administração](01-administracao.png), [perfil técnico](02-tecnica.png), [portal](03-portal.png), [conta cliente](04-conta-portal.png).

A [lista de convites](05-convites.png) foi conferida com a conta administrativa no ambiente fictício. Regressão automatizada final após o ajuste da fila de aprovação: 259 testes, 3470 asserções, zero falhas e zero erros. A implementação local está pronta para o roteiro de homologação.
