# DEV-029A — Solicitação do Cliente

Implementação e verificação locais em 19/12/2026. Aguardando homologação do desenvolvedor. Referências CA-01/03, CT-01/03, RN-TEN-002/003, RN-ACL-001/006, RN-CLI-001–004, RN-SRV-002/004/006, RN-PRO-001–005, RN-NUM-006, RN-AUD-001–005 e UX-16.

## Roteiro para homologação

Acessar [Comercial → Solicitações](http://send.test/app/ui-preview-atlas/customer-requests) no Atlas Metrologia (Demo) com a conta de demonstração existente `homologacao.interno@send.test`. A conta reúne as permissões de atendimento e comercial. Os números abaixo são identificadores locais de registros fictícios.

| Cenário | Verificação |
|---|---|
| [Nova solicitação](http://send.test/app/ui-preview-atlas/customer-requests/create) | Escolher cliente, manter quantidade 1 e informar “O aparelho de medir pressão está com defeito”. Salvar sem serviço, tipo, equipamento ou TAG. |
| [Rascunho #1](http://send.test/app/ui-preview-atlas/customer-requests/1) | Editar os detalhes ou adicionar itens. Anexar uma foto ou PDF no detalhe. Conferir o histórico e confirmar o encaminhamento ao comercial. |
| [Necessidade pendente #2](http://send.test/app/ui-preview-atlas/customer-requests/2) | Gerar proposta, conferir o relato, selecionar o serviço e completar os dados. Voltar sem salvar deve manter a solicitação pendente. |
| [Dois itens #3](http://send.test/app/ui-preview-atlas/customer-requests/3) | Conferir o relato livre e a consultoria identificada. No formulário comercial, verificar a sugestão de preço do segundo item e completar o primeiro. Ao salvar, conferir o vínculo nos dois sentidos. |
| [Cancelada #4](http://send.test/app/ui-preview-atlas/customer-requests/4) | Consultar a justificativa e o histórico. Edição e conversão ficam indisponíveis. |
| [Convertida #5](http://send.test/app/ui-preview-atlas/customer-requests/5) | Comparar o relato e o anexo preservados com a [proposta em rascunho #7](http://send.test/app/ui-preview-atlas/proposals/7). O serviço preenchido no comercial não altera a solicitação original. |
| [Proposta direta](http://send.test/app/ui-preview-atlas/proposals/create) | Confirmar que o comercial pode iniciar uma proposta sem origem. |

Salvar a proposta cria o rascunho comercial, sem número oficial ou OS. A formalização e o aceite continuam seguindo as DEV-030 e DEV-031. O campo legado da OS foi preservado.

## Acessos e dados

- Atendimento usa `customer_requests.view` e `customer_requests.manage`. Comercial usa `customer_requests.view`, `customer_requests.convert` e `proposals.manage`. Cadastros rápidos de cliente, contato, instalação e equipamento dependem das permissões próprias. Serviços são selecionados sem cadastro rápido financeiro.
- Os valores do catálogo e da proposta ficam fora das telas e respostas de solicitações. Texto e arquivos são fornecidos pelo usuário. Não há classificação automática do conteúdo digitado ou anexado.
- A migration incremental foi aplicada em `send_dev` e `send_test`. O seeder `php artisan db:seed --class=CustomerRequestPreviewSeeder` restringe-se ao Atlas local já preparado, confere o papel exclusivo de homologação completa e provisiona os quatro cenários iniciais. A quinta solicitação foi criada pelo navegador. Os dois vínculos temporários usados pelo navegador foram desativados ao fim do roteiro. Nenhuma credencial é versionada.
- A decisão sobre permissões financeiras globais permanece pendente. Não houve mudança de numeração, do fluxo de autorização operacional ou de produção.

## Evidências visuais

O roteiro em Chrome local usou perfis fictícios separados, janelas de 1440 e 390 px e o servidor Herd. A barra flutuante de desenvolvimento do Herd foi ocultada no navegador de teste para permitir os cliques no rodapé móvel.

- [Lista desktop](01-lista.png) e [lista mobile](02-lista-mobile.png).
- [Cadastro mobile](03-form-mobile.png), [cadastro desktop](04-form.png), [descarte](05-descarte-mobile.png) e [validação junto ao campo](15-validacao.png).
- [Detalhe mobile](06-detalhe-mobile.png), [detalhe desktop](07-detalhe.png) e [confirmação do encaminhamento](08-confirmacao.png).
- [Visão comercial](09-fila-comercial.png), [proposta preenchida](10-proposta.png) e [proposta mobile](11-proposta-mobile.png).
- [Proposta salva](12-convertida.png), [origem vinculada](13-origem.png) e [visão do atendimento após conversão](14-convertida-mobile.png).
- [Confirmação de cancelamento](16-cancelamento.png), [justificativa da solicitação cancelada](17-cancelada.png) e [seleção de serviço sem preço](18-servico.png).

Verificados Cancelar sem alterações, preservação com Escape e Continuar editando, descarte com navegação atrasada em 1,65 s sem segundo aviso, seleção por teclado, envio de PNG e download privado com retorno HTTP 200, encaminhamento e conversão. O acesso do atendimento à solicitação convertida preserva o histórico sem abrir a proposta. A validação visual local não substitui o aceite dos usuários.

## Validações técnicas

- PHP 8.5.1 do Herd, extensões CLI, `composer validate` e `composer check-platform-reqs --lock` verificados. Dependências inalteradas.
- A suíte de solicitações cobre relato livre, itens, vínculos, versões desatualizadas, isolamento, anexos privados, permissões, HTML, estado e efeitos Livewire, transições e conversão. Dois processos com conexões independentes aguardam o mesmo bloqueio MySQL. A primeira gravação cria a proposta e a segunda é rejeitada. O teste de integração comercial confirma uma única OS após o aceite repetido.
- O Puppeteer não encontrou o navegador no cache inicial. A regressão foi repetida com o Chrome instalado. O limite CLI padrão de 128 MiB interrompeu a suíte completa no teste de telefones. A execução integrada usa 512 MiB somente no processo PHPUnit, conforme a DEV-041.

### Resultado final

A suíte completa terminou com **267 testes e 3.590 asserções**, sem erros, falhas ou testes ignorados, em 2 min 38,794 s. Pico de memória de 161 MB. O ambiente de testes utilizou PHP 8.5.1, MySQL 8.4, Redis e Google Chrome. O build de frontend, o Pint para os arquivos PHP alterados e novos e a verificação do diff passaram.

```sh
export PDF_CHROME_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'
export PUPPETEER_EXECUTABLE_PATH="$PDF_CHROME_PATH"
PDF_TEST_REDIS=true php -d memory_limit=512M vendor/bin/phpunit --log-junit /tmp/send-dev029a-junit.xml
npm run build
git ls-files --modified --others --exclude-standard | grep '\.php$' | grep -v 'blade.php' | xargs vendor/bin/pint --test
git diff --check
```
