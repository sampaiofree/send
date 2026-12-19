# DEV-042 — Performance e operação local

## Medições

Fixture transacional em `send_test`: 1202 equipamentos fictícios, 601 ocorrências e 1500 eventos adicionais de auditoria. A paginação usa renderização Livewire real em PHP/MySQL. A consulta por prazo lê lotes de 150 equipamentos antes da paginação. O portal foi medido por requisições HTTP de teste autenticadas. Tempos locais sem carga concorrente externa e sem latência de rede de staging.

| Cenário | SQL antes | SQL depois | p95 local de amostra |
|---|---:|---:|---:|
| ATV-01, 25 linhas | 316 | 10 | — |
| ATV-01, 50 linhas | 616 | 10 | — |
| ATV-01, alternância 25/50 (10 amostras) | — | 10 máximo | 87,6 ms |
| ATV-01, filtro 50 linhas (5 amostras) | 670 | 60 máximo | 360,7 ms |
| AUD-01, paginação 25/50 (5 amostras) | 106 | 8 máximo | 31,3 ms |
| POR-05, 15 linhas (5 amostras) | — | 9 máximo | 12,7 ms |

A causa do N+1 era a repetição de verificações de permissão e vínculo por linha durante a renderização. `AuthorizedListRecords` reautoriza a lista no mount/hydrate. `RendersPermissionSnapshot` reaproveita a consulta de permissões somente durante a renderização da listagem, limpando-a ao final e no middleware de contexto. As Actions, downloads e novas requisições continuam verificando permissões atuais. Teste direto de revogação com lista aberta aprovado. Os testes de performance guardam limites de quantidade de SQL e verificam os resultados reais. A meta proposta de p95 de 2 s em ambiente representativo é preliminar, e ainda deve ser medida no staging externo com volume/carga e rede reais.

## Backup e restauração local

Em 19/12/2026 foi criado um backup lógico consistente de `send_dev` (17 tenants de demonstração, nenhum tenant fora de `ui-preview-*`) e do armazenamento privado. A restauração foi feita no esquema novo e independente `send_restore_dev042_20261219_171845` dentro do MySQL local. O armazenamento foi extraído em um diretório privado separado. Nenhum banco existente foi apagado ou substituído.

Resultados obtidos:

- SHA-256 dos dois arquivos de backup verificado após a criação.
- 70 tabelas com contagens idênticas na origem e no clone.
- 244 FKs verificadas por anti-join, zero referências órfãs.
- 35 arquivos `ready` restaurados, todos com tamanho e SHA-256 idênticos ao manifesto do clone.
- 11 certificados, 6 ponteiros vigentes, 6 revisões publicadas, 2 canceladas, 2 substituídas, 1 aprovada, 1 devolvida e 1 rascunho. Zero inconsistências nas referências dos PDFs publicados/históricos e tokens públicos.
- Digest da projeção (IDs, tokens, estados e hashes) idêntico na origem e no clone.
- Artefatos mantidos localmente em `storage/app/verification-backups/dev042-K6Q77e3x` (diretório 0700, arquivos SQL e TAR 0600, ignorado pelo Git). O esquema separado permanece disponível para verificação. O backup contém dados privados de demonstração e deve permanecer protegido.

## Operação

- PHP 8.5.1 CLI real, `composer validate` e `composer check-platform-reqs --lock` aprovados. MySQL 8.4 e Redis 8.4 dedicados disponíveis localmente. Build executado com Vite. Workers Redis de teste processam documentos reais de demonstração com retry sem duplicidade e cleanup de contexto. `php artisan queue:monitor redis:default --max=100` mostrou fila local sem itens pendentes, reservados ou atrasados.
- Scheduler lista `portal:expire-downloads` a cada 10 minutos. A execução local removeu 2 lotes temporários expirados e preservou a auditoria. Logs de limpeza registram apenas contagem. O armazenamento de documentos é privado.
- `https://send.test` não passou pela verificação TLS do hostname com `curl` (certificado local sem SAN correspondente). As verificações no Herd foram por HTTP local. Nenhuma configuração externa de TLS, servidor, DNS, worker ou scheduler foi alterada.
- A restauração realizada foi **local**. O backup externo criptografado, a política de retenção, o teste de restauração no ambiente externo, o domínio/TLS válido, workers e scheduler supervisionados, rotação de logs, e a validação de PHP-FPM/CLI/extensões no destino exigem staging autorizado e os insumos de G07.

## Critérios para staging autorizado

1. Confirmar destino, identidade, domínio e política de backup/retenção com o responsável. Restringir acesso, verificar HTTPS com confiança no certificado e hostname, cookies seguros e APP_DEBUG desativado.
2. Verificar PHP 8.5.x no CLI, FPM e trabalhadores, extensões, `composer check-platform-reqs --no-dev`, renderizador Chromium e dependências. Usar lockfiles e build reproduzível.
3. Aplicar migrations revisadas após backup consistente. Configurar workers Redis com timeout menor que retry_after e reinício coordenado, scheduler em execução única, falhas e alertas operacionais. Logs com rotação e sem credenciais/tokens privados.
4. Medir listas com dados fictícios representativos, latência p95 externa, carga concorrente, PDF e ZIP. Backup externo em destino autorizado e restauração isolada, comparando FKs, números, vínculos, QRs, hashes e bytes dos arquivos. Registrar resultados e evidências antes do aceite DEV-043/044.

DEV-042 local deixa o ambiente preparado para homologação consolidada. A operação externa permanece dependente do fornecimento de infraestrutura e autorização.

Na regressão integrada final, as medições p95 foram 85,7 ms (ATV-01), 373,1 ms (filtro de prazo), 30,6 ms (AUD-01) e 12,5 ms (POR-05), com os mesmos máximos de consultas. **259 testes, 3470 asserções, aprovados**. Ver [DEV-041](../DEV-041/README.md). A fotografia do backup local precede a preparação das novas contas de homologação DEV-043.
