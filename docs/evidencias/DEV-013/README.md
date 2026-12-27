# DEV-013 — Numeração transacional e configuração

**Data** 17/12/2026

**Referências** RF-14, CFG-05, ADR-04, RN-NUM-001–008, CA-12, CT-22, RN-AUD, PV-09 e G02.

**Situação** implementada localmente e disponível para homologação com séries fictícias.

## Sequências prontas para uso

Em Configurações → Numeração de documentos, uma empresa nova já recebe as prévias abaixo. A empresa só precisa abrir **Editar** se desejar personalizar a numeração. O servidor gera a chave interna. O contador começa em 1, com pelo menos cinco dígitos, ano completo, reinício anual no fuso da empresa e sufixo adicional vazio.

| Documento | Exemplo de homologação |
|---|---|
| Propostas | `PROP-00001/2026` |
| Ordens de Serviço | `OS-00001/2026` |
| Certificados em sequência única | `CERT-00001/2026` |
| Certificados acreditados, se separados | `CERT-A-00001/2026` |
| Certificados não acreditados, se separados | `CERT-NA-00001/2026` |

- **Editar** abre o painel lateral de cada tipo. A tela usa uma sequência por empresa para propostas e outra para ordens de serviço. Em Certificados, **Separar a numeração por acreditação** abre dois formatos preenchidos e editáveis. Ao voltar a um modo já usado, cada sequência retoma seu contador. Dígitos e sufixo ficam em **Mais opções de formato**.
- **Ajustar contador** fica no menu ao lado de Editar para configurações ativas já salvas. No modo separado, escolha a classificação. O modal mostra o período e exige motivo e confirmação. O sistema recusa o ajuste se o período mudou ou se a sequência saiu de uso enquanto o modal estava aberto.
- A página não oferece criação livre, troca manual de vínculo ou ações de tabela. A prévia não grava dados. A primeira edição ou reserva de um tipo principal sem cadastro persiste o padrão. A simplificação não requer migração. Registros sem vínculo permanecem preservados. Se o tipo só tiver registros legados sem vínculo, é necessária conferência para a associação inicial interna. O Atlas Demo mantém os formatos fictícios próprios e a separação por acreditação.
- A seleção em `reserveForIssuance` usa a classificação efetiva confirmada, com transação, RBAC, auditoria e isolamento por empresa. As repetições respeitam o número e o contexto originais até depois de troca de modo ou abandono. Não há emissão de documentos nesta etapa. Os exemplos continuam sujeitos a PV-09 e G02 antes de uso real pela SEND.

### Evidências do ajuste

| Tela | Desktop | Celular |
|---|---|---|
| Empresa nova | [Formatos padrão](desktop-simplificada.png) | [Formatos padrão](mobile-simplificada.png) |
| Edição de certificados | [Painel](desktop-edicao-simplificada.png) | [Painel](mobile-edicao-simplificada.png) |
| Numeração separada | [Antes do ajuste](desktop-por-acreditacao.png) | [Após o ajuste](mobile-por-acreditacao.png) |
| Menu de contadores | [Desktop](desktop-menu-contador.png) | [Celular](mobile-menu-contador.png) |
| Confirmação | [Ajuste de não acreditados](desktop-confirmacao-contador.png) | [Contador atualizado](mobile-confirmacao-contador.png) |

No Chrome com Herd, a verificação cobriu 1440 × 1000 e 390 × 844, sem transbordamento horizontal. Foram conferidos foco com Tab, prévias, gravação dos formatos prontos e legibilidade das duas opções de ajuste. A única mudança de contador afetou os certificados não acreditados. A prévia passou de 1 para 25, mantendo os acreditados em 1. A empresa fictícia terminou com quatro sequências, um registro de auditoria de ajuste, limite consumido de 24 e zero reservas. A conta temporária foi desativada e sua senha substituída.

### Validação do ajuste

- PHP 8.5.1, extensões, `composer validate --strict` e `composer check-platform-reqs --lock` verificados. A rota `settings/numbering` continua única.
- `PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" PDF_TEST_REDIS=true php artisan test` passou com 155 testes e 1.507 asserções em 48,43 s.
- A cobertura inclui ausência das antigas ações, tentativas de informar IDs ou tipos indevidos, preservação das sequências existentes, mudança de modo durante o ajuste, RBAC e isolamento multiempresa.
- Dois cenários com seis processos e conexões MySQL independentes por cenário. A primeira reserva automática criou uma única sequência e cinco números distintos de 1 a 5. O cenário com sequência existente produziu 100 a 104. Em ambos, a repetição manteve a reserva original e o abandono não liberou o número.
- `vendor/bin/pint --test`, `npm run build` e `git diff --check` aprovados.

## Registro da entrega anterior

As capturas e os resultados abaixo documentam a implementação anterior ao ajuste de interface.

## Entrega

- Migration incremental 000019 cria `document_sequences`, `document_sequence_counters` e `document_numbers`. FKs compostas preservam o tenant, a identidade da série, o tipo documental e o vínculo do responsável. Unicidade por série/período/contador, por tipo/número normalizado e por chave de solicitação no tenant.
- Configurações → Numeração de documentos apresenta listagem com busca, filtros, situação, prévia e cadastro/edição em painel lateral. Uma série é identificada pelo tipo de documento e por sua chave permanente. Séries de certificado acreditado e não acreditado podem ser configuradas independentemente.
- O formato de homologação concatena prefixo, contador com preenchimento mínimo por zeros, ano opcional separado por barra e sufixo. Exemplo fictício `DEMO-CA-00120/2026`. O contador inicial é positivo, limitado ao inteiro sem sinal de 32 bits previsto na modelagem. O preenchimento aceita 1 a 19 dígitos e o limite de incremento utiliza o inteiro seguro de 64 bits do PHP. O reinício anual exige ano na identificação e considera o fuso horário cadastrado no tenant.
- A prévia faz somente leituras. Ajustes do contador são operações contextuais com confirmação, indicação do período e motivo auditado. Antes de inicializar o período, o contador inicial pode ser corrigido. Após inicialização, o próximo valor só avança. Saltos deliberados permanecem retirados da faixa disponível. A confirmação aberta em um período anterior é recusada.
- `DocumentNumberAllocator` reserva em transação curta, reutilizando a trava de autorização do tenant e bloqueando série e contador. Inicializa o período com restrição única. A chave de solicitação persistente evita nova reserva em reenvio, inclusive após abandono, mudança de ano ou inativação da série. Reservas confirmadas têm número, snapshot, origem e responsável preservados. A atribuição exige o tipo esperado e o abandono é definitivo. As revisões futuras referenciarão o número da identidade original.
- `SaveDocumentSequence` valida formatos e ajustes comparando números registrados e séries ativas no período aplicável. Cada nova reserva revalida a identificação normalizada, inclusive quando uma colisão futura decorrer de configuração ou legado, e a constraint MySQL protege contra duplicação. Operações que encontram colisão encerram a transação sem avançar o contador.
- A API interna de legado preserva exatamente a identificação externa e recebe o ano civil explícito. Contador reconhecível ocupa o respectivo slot e avança o limite sob lock quando necessário, com auditoria própria. Identificação sem contador reconhecível permanece com contador nulo e unicidade do número normalizado.
- RBAC existente (`numbering.manage`), Policy da série, scopes, confirmação nativa de ativação/desativação, auditoria append-only e proteção dos models contra alteração retroativa e exclusão. Reservas e contadores são administrados pelas operações de domínio. A única rota do catálogo é a de configuração de séries.

A numeração real da SEND, o início de cada série real, o momento de reserva nos fluxos documentais e o procedimento de reclassificação permanecem sujeitos à homologação de PV-09/G02. A integração com propostas, ordens de serviço, documentação técnica e revisões pertence às respectivas tarefas futuras. A reserva deve ser persistida por commit antes de efeitos externos, como renderização e publicação.

## Validação

| Verificação | Resultado |
|---|---|
| `php -v` / `php -m` | PHP Herd 8.5.1, extensões previstas presentes |
| `composer validate --strict` | Aprovado |
| `composer check-platform-reqs --lock` | Todos os requisitos satisfeitos |
| `php artisan migrate --force` | Migration 000019 aplicada em send_dev. Mesma migration aplicada pela suíte em send_test |
| `PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" PDF_TEST_REDIS=true php artisan test` | 145 testes aprovados, 1.297 asserções, 27,24 s. MySQL 8.4, Chrome e Redis reais |
| `vendor/bin/pint --test` | Aprovado |
| `npm run build` | Aprovado, Vite 8.4.4 |
| `git diff --check` | Aprovado |

### Concorrência e integridade

`DocumentNumberConcurrencyTest` abriu seis processos PHP e seis conexões MySQL distintas. O processo principal manteve a trava de tenant até que todos os workers estivessem prontos, no primeiro período ainda sem contador. Cinco solicitações únicas receberam 100 a 104. A requisição repetida recebeu a mesma reserva, resultando em cinco identificadores únicos e somente uma linha de contador. Após abandonar a reserva compartilhada, a repetição manteve a identidade abandonada e a próxima solicitação recebeu 105. O teste utiliza exclusivamente um tenant fictício comprometido em send_test para visibilidade entre processos. O tenant e a conta foram desativados ao final, preservando os registros de teste.

Os demais testes de numeração cobrem a virada de ano em São Paulo mesmo quando a data UTC já avançou, sequência contínua, formato anual obrigatório, colisões entre séries, identificação externa, correção do contador inicial, avanço sem retrocesso, confirmação expirada por mudança de período, atribuição por tipo, imutabilidade, auditoria e isolamento de FKs, permissões e operações Filament.

## Evidências visuais

Capturas do Filament real pelo Laravel Herd, em Chrome desktop 1440 × 1000 e celular 390 × 844. Larguras renderizadas verificadas. Navegação por teclado conferida no painel lateral. Uma série de demonstração foi criada pelo navegador com prévia `DEMO-VIS-0075/2026-X`; o ajuste confirmado alterou a prévia para `DEMO-VIS-0090/2026-X`. No MySQL de desenvolvimento, o contador ficou em 89, próximo 90, com um evento de auditoria de ajuste e zero reservas. A conta temporária das capturas foi desativada e sua senha substituída.

| Tela | Desktop | Mobile |
|---|---|---|
| Listagem | [Desktop](desktop-listagem.png) | [Mobile](mobile-listagem.png) |
| Configuração e prévia | [Desktop](desktop-configuracao.png) | [Mobile](mobile-configuracao.png) e [prévia](mobile-previa.png) |
| Série salva | [Desktop](desktop-serie-salva.png) | |
| Confirmação de ajuste | [Desktop](desktop-ajuste.png) | [Mobile](mobile-ajuste.png) |
| Contador ajustado | [Desktop](desktop-contador-ajustado.png) | |

A homologação interativa está disponível em [Atlas Demo, numeração de documentos](http://send.test/app/ui-preview-atlas/settings/numbering). Foram configuradas cinco séries fictícias no Atlas, com prefixos DEMO e sem reservas. A preparação pode ser repetida por `php artisan send:preview --numbering`, preservando séries existentes.

**Próxima etapa** aguardar autorização específica para DEV-014.

## Alinhamento de Editar em 24/12/2026

Em CFG-05 (RF-14), Atendimentos, Certificados e Laudos compartilham a coluna de ações à direita. A edição continua condicionada a `numbering.manage` em **Configurações da empresa** e aos bloqueios existentes de cada sequência.

- `vendor/bin/phpunit tests/Feature/Numbering/DocumentNumberingTest.php tests/Unit/PermissionGroupsTest.php` passou com 21 testes e 331 asserções. O teste de Atendimentos verifica também a ordem do título, da prévia e da ação.
- No Chrome, o HTML renderizado pelo Laravel com dados fictícios e o tema compilado foi medido em 320, 390, 768, 1024 e 1440 px. Os botões tiveram a mesma posição horizontal e a página ficou sem rolagem horizontal nos três cenários (Atendimentos, Laudos com menu de contador e quatro tipos legados).
- A medição usou páginas estáticas. A consulta de notificações do Livewire gerou o aviso de conexão esperado nesse ambiente, sem afetar as linhas medidas. A edição foi testada pelo PHPUnit.
- Pint no arquivo de teste e `npm run build` passaram.
