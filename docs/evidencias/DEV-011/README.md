# DEV-011 — Equipamentos e instrumentos

**27/12/2026.** O [cadastro pelo Atendimento](cadastro-tecnico/README.md) passou a aceitar especificações opcionais no próprio painel. As evidências anteriores registram o fluxo da época.

**Data:** 17/12/2026. **Situação:** implementação local concluída, aguardando homologação.

Referências: RF-03, ATV-01–03, RN-ATV-001–007, RN-TEN-002/003, RN-ACL-001/006, RN-AUD-001/002/008, CA-01 e CT-01.

## Entrega

- Migration incremental `2026_12_17_000017_create_assets.php` aplicada em `send_dev` e `send_test`. Campos comuns relacionais, JSON estruturado, CHECK de situação e FKs compostas por tenant, cliente, instalação, tipo e versão. Identificação interna automática EQP-000001 e seguintes, com contador por tenant, transação, lock e restrição de unicidade. Código imutável no fluxo Eloquent.
- Cadastro com cliente e tipo obrigatórios, nome/descrição e demais dados comuns opcionais conforme modelagem. TAG e número de série são indexados; coincidências dentro do cliente geram aviso com os registros e links de consulta, exigindo reconhecimento antes de salvar. A Action revalida as coincidências.
- `SaveAsset`, `AssetPolicy`, `AssetStatus`, `Asset` e `AssetBuilder` reutilizam o RBAC `assets.manage`, TenantContext, AuthorizationTransaction e ActivityRecorder. Registros com vínculos inativos continuam editáveis e consultáveis; novos vínculos exigem entidades ativas. A mudança de situação é auditada e exclusões Eloquent são bloqueadas.
- `SpecificationValidator` da DEV-010 valida texto, inteiro, decimal, booleano, data e seleção, inclusive obrigatoriedade, opções e limites. Inteiros e decimais mantêm precisão como strings, e booleanos permanecem tipados. Cada equipamento usa sua versão de schema nos formulários e detalhes. Alterações em CFG-01 preservam os campos antigos. Em conflito durante um cadastro, a gravação é recusada e os dados continuam no formulário; a ação **Atualizar campos** exige confirmação, mantém os valores de definições idênticas e solicita revisão dos demais. A troca explícita de tipo no cadastro exige reconhecimento e preserva a versão e valores anteriores na auditoria.
- Menu Equipamentos e Instrumentos com pesquisa, filtros de cliente/tipo/localização/situação, ordenação, paginação e ações contextuais. Páginas dedicadas de cadastro, edição e detalhes; equipamentos do cliente em CLI-02 com ação Novo equipamento e cliente preselecionado. Em celular, as informações da identificação, cliente, tipo e localização são agrupadas na descrição da linha. Os rótulos longos do menu quebram linha no tema compartilhado. Confirmações Filament, alertas nativos, mensagens de campo e feedback seguem o padrão global de alertas.
- Formulário e Action disponíveis para futura reutilização. Os cadastros usam apenas a estrutura aprovada da DEV-011.

## Validação técnica

| Verificação | Resultado |
|---|---|
| PHP Herd CLI e binário FPM | 8.5.1, extensões necessárias presentes |
| MySQL | 8.4, InnoDB, integração na base dedicada send_test |
| Composer validate --strict / check-platform-reqs --lock | Aprovados |
| Testes específicos DEV-011 | 7 testes, 108 asserções |
| Suíte integral com Chromium e Redis reais | 128 testes, 995 asserções, 19,98 s |
| Laravel Pint --test | Aprovado |
| npm run build | Aprovado, Vite 8.4.4 |
| git diff --check | Aprovado |

Comando da suíte: `PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" PDF_TEST_REDIS=true php artisan test`.

Os testes específicos em `tests/Feature/Assets/AssetTest.php` cobrem os seis tipos de especificação (incluindo entradas inválidas, precisão decimal e booleano falso), equipamentos sem TAG/série, coincidências legítimas e exclusão da própria identidade na busca, integridade relacional MySQL, unicidade e imutabilidade da identificação, bloqueio cruzado por tenant e falta de permissão, autorização do técnico sem permissão de configuração de tipo, desativação de relações e retenção de vínculos existentes, troca explícita de tipo com auditoria, edição histórica após mudança do schema, recuperação de formulário desatualizado com valores preservados e fluxos reais de criação/edição/listagem/detalhes/cliente no Filament.

### Concorrência em MySQL real

Prova adicional com processos PHP independentes, utilizando a Action de produção em um tenant fictício isolado de `send_dev`. Os resultados observados foram:

| Cenário | Resultado |
|---|---|
| Dois cadastros simultâneos sem identificadores externos | EQP-000005 e EQP-000006, ambos aceitos |
| Dois cadastros simultâneos com a mesma TAG | EQP-000007 aceito; segundo recusado com `confirm_duplicates` até reconhecimento |
| Configuração de schema com lock e cadastro concorrente com versão anterior | Atualização confirmada; cadastro recusado em `asset_type_id` após esperar o lock (0,603 s) |

As FKs e o CHECK foram testados também por atualizações SQL deliberadamente inválidas na base de testes, dentro de transações. A suite verifica constraint de código duplicado pelo MySQL.

## Evidências visuais

Capturas do Filament real no Chromium, desktop 1440 × 1000 e mobile 390 × 844, com dados fictícios. Conferida a largura do documento em ambos os tamanhos, inclusive o agrupamento responsivo da tabela e a abertura do menu. O clique contextual no detalhe de cliente abriu o cadastro com Atlas Equipamentos preselecionado. A confirmação foi exercitada no navegador com Enter, Tab e Escape, inclusive a emissão da notificação de sucesso após persistir a situação.

| Tela | Desktop | Mobile |
|---|---|---|
| Listagem | [Desktop](desktop-listagem.png) | [Mobile](mobile-listagem.png) |
| Cadastro dinâmico | [Desktop](desktop-cadastro.png) | [Mobile](mobile-cadastro.png) |
| Edição | [Desktop](desktop-edicao.png) | [Mobile](mobile-edicao.png) |
| Detalhes | [Desktop](desktop-detalhe.png) | [Mobile](mobile-detalhe.png) |
| Aviso de coincidências | [Desktop](desktop-duplicidade.png) | [Mobile](mobile-duplicidade.png) |
| Equipamentos do cliente | [Desktop](desktop-cliente.png) | [Mobile](mobile-cliente.png) |
| Confirmação de situação | [Desktop](desktop-confirmacao.png) | [Mobile](mobile-confirmacao.png) |
| Menu e feedback | | [Menu](mobile-menu.png) · [Sucesso](mobile-sucesso.png) |

A homologação interativa está disponível no tenant fictício habitual Atlas, com quatro equipamentos demonstrativos nas três situações e permissão `assets.manage` atribuída ao papel de demonstração existente. O comando `php artisan send:preview --assets` foi executado duas vezes e preserva os registros já existentes. A senha habitual foi preservada. As contas temporárias de captura e prova concorrente foram desativadas.

http://send.test/app/ui-preview-atlas/assets

## Homologação pendente

Aprovação técnica e visual da DEV-011. Os schemas das demonstrações são fictícios, sujeitos à homologação do responsável técnico. A DEV-012 depende de autorização específica.
