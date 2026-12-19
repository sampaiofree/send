# DEV-030 — PDFs comerciais e revisões

Implementação local autorizada após a homologação DEV-029 em 19/12/2026. Referências RF-05, RN-PRO-005/008, RN-NUM-001–006, RN-TEN-005 e CT-05.

## Cenários de homologação

Empresa fictícia Atlas Metrologia (Demo), utilizando a conta de homologação anterior com a permissão `proposals.manage`.

| Cenário | Acesso | Resultado |
| --- | --- | --- |
| Rascunho disponível | [Abrir proposta](http://send.test/app/ui-preview-atlas/proposals/3) | Dez manômetros, total R$ 1.650,00, pronto para prévia e formalização |
| CT-05 | [DEMO-P-0010/26 — revisão 00](http://send.test/app/ui-preview-atlas/proposals/2?revision=2) | R$ 3.210,00, revisão anterior com PDF original preservado |
| CT-05 | [DEMO-P-0010/26 — revisão 01](http://send.test/app/ui-preview-atlas/proposals/2?revision=3) | R$ 3.300,00, revisão comercial vigente aguardando aprovação |
| Comercial | [DEMO-P-0011/26 — revisão 00](http://send.test/app/ui-preview-atlas/proposals/1?revision=1) | Modelo comercial simples, R$ 800,00, aguardando aprovação |

A prévia inicial foi gerada sem numeração. As propostas da DEV-029 foram formalizadas pela interface. A revisão 01 foi criada com justificativa e preço alterado mantendo o número principal. O ponteiro comercial permaneceu na revisão 00 durante a elaboração e avançou após a formalização. A revisão 00 continuou acessível, com dados e bytes do PDF preservados.

## PDFs de demonstração

- [Prévia técnica, sem número definitivo](previa-tecnica.pdf)
- [Técnico-comercial, revisão 00](tecnica-revisao-00.pdf)
- [Técnico-comercial, revisão 01](tecnica-revisao-01.pdf)
- [Comercial simples, revisão 00](comercial-revisao-00.pdf)

Todos os PDFs de demonstração acima possuem página A4 e foram inspecionados visualmente e pelo extrator de texto. Os três PDFs formalizados foram obtidos no navegador e comparados com os arquivos privados e respectivos hashes no banco.

| Documento | SHA-256 do PDF |
| --- | --- |
| DEMO-P-0010/26 Rev. 00 | `10f4abb984b79af909b929856a5aa1336f97c4d72acf591c9d994154b3a804e6` |
| DEMO-P-0010/26 Rev. 01 | `50c90b799bea28e6e0efe0ad29e3593d9f08949f022d2796f57e2343c92b76ba` |
| DEMO-P-0011/26 Rev. 00 | `b35102103ec4946debbe855ffb81c74f95a0820771f8ebdfd5e2608926dc202d` |

## Evidências da interface

- [Rascunho](01-rascunho.png)
- [Confirmação da formalização](02-confirmacao.png)
- [Revisão 00 formalizada](03-revisao-00.png)
- [Criação de nova revisão](04-criar-revisao.png)
- [Revisão em elaboração](05-revisao-em-elaboracao.png)
- [Revisão 01 formalizada](06-revisao-01.png)
- [Consulta da revisão anterior](07-revisao-anterior.png)
- [Proposta comercial](08-comercial.png)
- [Listagem](09-listagem.png)
- [Consulta móvel](10-mobile.png)

## Implementação

- Migration incremental `2026_12_19_000042_enable_proposal_issuance.php` aplicada no MySQL de desenvolvimento e testes. Garante revisão-base, somente um rascunho, metadados de formalização e vínculo único de PDF.
- `IssueProposalRevision` usa o cálculo existente e a sequência comercial configurada. A reserva é idempotente. Geração/armazenamento privados ocorrem fora do lock de preparação, com revalidação do fingerprint e snapshot sob lock antes da formalização. Falhas conservam a reserva para nova tentativa.
- `ProposalSnapshot` congela campos comerciais e operacionais, emissor, identidade visual e checksum do modelo. Os modelos Blade v1 de demonstração contêm escopo, itens, valores e condições. A versão técnica contém as responsabilidades aplicáveis.
- `CreateProposalRevision` preserva o número e os dados comerciais da revisão-base até que o novo rascunho seja formalizado. A data do novo rascunho usa o dia corrente da empresa. A validade que já expirou precisa ser preenchida novamente. A confirmação exige escopo, pagamento, prazo e validade vigente.
- Finalidade privada `proposal_pdf`, FKs compostas, policy por proposta e leitura com SHA-256. Os endpoints de prévia e consulta são autorizados por tenant e proposta.

## Validação

- Plataforma PHP 8.5.1 e MySQL 8.4, Composer validate e check-platform-reqs --lock aprovados.
- Testes direcionados finais: 8 testes, 138 asserções. Cobertura de prévia, numeração, formalização, reenvio, revisão, edição concorrente, falha de geração, autorização, múltiplas páginas, logo, alteração posterior de cadastro/marca e integridade do PDF.
- Regressão completa com PDF/Redis aprovada, 241 testes e 3006 asserções. Pint, build Vite e git diff --check executados com sucesso.
- Chrome/Herd: prévia, confirmação, formalização de ambos os modelos, criação, edição e formalização da revisão 01, consulta e download da versão 00, consulta móvel sem rolagem horizontal. Integridade do primeiro PDF reconferida após a revisão.

A homologação é de demonstração. Os modelos visuais comerciais oficiais da SEND poderão ser homologados a partir das referências empresariais. A aprovação manual e conversão idempotente em OS seguem DEV-031, com G06/PV-10.
