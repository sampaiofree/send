# DEV-010 — Tipos e schemas técnicos versionados

**Data:** 17/12/2026. **Situação:** implementação local concluída, aguardando homologação.

Escopo RF-03, CFG-01, RN-ATV-004/005, RN-TEN-002/003, RN-ACL-001/006, RN-AUD-001/002/008 e CA-01.

## Edição do tipo

**27/12/2026 · CFG-01, RF-03, RN-ATV-004/005 e CA-13.** A [página de edição](../../../app/Filament/Resources/AssetTypeResource.php) mostra a versão carregada ao lado da identificação, além do nome e do controle Ativo. O contador acompanha os campos técnicos do formulário. Cada linha recolhida destaca o nome e separa o tipo, a unidade e a exigência de conferência. A linha aberta recebe destaque e os erros de validação continuam abrindo os campos correspondentes.

**Prévia do formulário** usa a configuração em edição. O motivo opcional fica em seção própria e acompanha a versão criada quando os campos técnicos mudam. Editar apenas o nome mantém a versão. A criação e o cadastro rápido preservam seus formulários.

| Tela com dados fictícios | Desktop | Tablet | Celular |
|---|---|---|---|
| Edição do tipo | [1366 px](edicao/pagina-1366.png) | [820 px](edicao/pagina-820.png) | [390 px](edicao/pagina-390.png) |
| Campo aberto | [1366 px](edicao/campos-1366.png) | [820 px](edicao/campos-820.png) | [390 px](edicao/campos-390.png) |

Verificação local com [AssetTypeTest](../../../tests/Feature/AssetTypes/AssetTypeTest.php) e cenário avulso no Chrome com PHP 8.5.1 e MySQL de testes. Conferir prévia, inclusão do quinto campo, abertura automática de uma linha com máximo inferior ao mínimo e preservação do valor digitado. Permissão mantida em **Cadastros** (`asset_types.manage`). Homologação com a SEND pendente.

**Resultado local.** A rodada de tipos e custódia passou com 27 testes e 308 asserções após repetir uma execução com espera por bloqueio no MySQL de testes. A verificação no [tema escuro](edicao/escuro-1366.png) também passou.

## Nomes dos tipos no catálogo local

Em 23/12/2026, a edição auditada por `SaveAssetType` com a permissão `asset_types.manage` retirou o sufixo “(Demo)” de Manômetro, Termômetro e Balança. A comparação antes e depois confirmou a preservação de IDs, códigos, versões técnicas, 49 equipamentos e seis vínculos explícitos com serviços. Os nomes dos equipamentos individuais permanecem iguais.

Os exemplos de tipos, equipamentos e compatibilidade de serviços usam os novos nomes. O PHPUnit local passou em AssetTypeTest, AssetCustodyTest e ServiceCatalogTest com 32 testes e 413 asserções. Pint e a verificação de sintaxe passaram nos dois arquivos PHP alterados.

## Entrega

- Migration incremental `2026_12_17_000016_create_asset_types.php` com `asset_types`, `asset_type_versions`, unicidade por tenant, FKs compostas para tipo, versão vigente e autor, e rollback bloqueado se houver histórico.
- `AssetType`, `AssetTypeVersion`, `AssetTypeVersionBuilder` e `AssetTypePolicy`. A permissão preexistente `asset_types.manage` é revalidada no painel e na Action.
- `SaveAssetType` serializa gravações com lock de tenant e tipo, valida a versão informada pelo editor e registra mudanças com auditoria atômica. Alterações de rótulo, tipo, unidade, limites, opções, obrigatoriedade e ordem criam nova versão; alterações exclusivamente de nome, situação ou descrição conservam a versão.
- Identificadores de tipo e campo gerados no servidor; remoção preserva o schema anterior. Chaves de campos retirados são recusadas em versões futuras. As versões ficam disponíveis ao domínio para consulta e validação histórica.
- `SpecificationValidator::schema()` valida e normaliza a definição; `SpecificationValidator::values()` valida os valores na versão fornecida. Texto, inteiro, decimal, booleano, data e seleção suportados. A comparação de números usa `BigDecimal` do Brick Math já instalado. Strings decimais preservam escala e representação, sem conversão a float. Limites numéricos, tamanho de texto e opções permitidas são declarativos. Desconhecidos, HTML e propriedades arbitrárias são recusados; nenhuma avaliação de código ou fórmula.
- `AssetTypeResource` e páginas Filament de listagem, criação e edição. Formulário dedicado com campos ordenáveis por arraste ou botões, controles condicionais, prévia com inputs correspondentes, alertas de alterações não salvas, busca e filtro de situação. Identificadores técnicos são ocultos. Sem editor JSON operacional.
- Reutilização do mapeamento de erros de formulário via `FormErrors`. Demonstração local através de `php artisan send:preview --asset-types`, executada duas vezes com preservação das amostras existentes.

## Validação técnica

| Verificação | Resultado |
|---|---|
| PHP Herd CLI | 8.5.1 |
| MySQL local | 8.4.13 |
| Composer validate --strict / check-platform-reqs --lock | Aprovados |
| Suíte integral com Chromium e Redis reais | 115 testes, 799 asserções, 16,62 s |
| Laravel Pint --test | Aprovado |
| npm run build | Aprovado, Vite 8.4.4 |
| git diff --check | Aprovado |

Comando da suíte: `PDF_CHROME_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" PDF_TEST_REDIS=true php artisan test`.

Os oito testes novos abrangem criação e edição pelo Filament, versionamento e preservação, reordenação, rejeição de chaves retiradas, validação de campos e valores, precisão, booleano falso, edição desatualizada, proteção contra alteração/exclusão de versões pelo Eloquent, permissão ausente, leitura e alteração entre tenants, FK de versão de outro tipo e unicidade do número de versão no MySQL real.

A concorrência foi exercitada também com dois processos PHP independentes sobre a balança do tenant fictício de capturas, ambos com a mesma versão esperada. Resultado observado: uma gravação aceita com versão 2 e a outra recusada como desatualizada. Nenhum número duplicado foi criado.

As tabelas e constraints foram criadas em send_dev e send_test. Uma primeira tentativa de acrescentar triggers de imutabilidade falhou porque o MySQL com binlog ativo exige privilégio indisponível para o usuário da aplicação. Após verificar a DDL integral de ambas as tabelas nas duas bases, a migration foi registrada no repositório de migrations existente. A implementação final utiliza a proteção de escrita Eloquent e constraints compostas. O bloqueio de escrita SQL direta sobre versões históricas permanece uma consideração de privilégios da implantação. Nenhuma infraestrutura ou dependência de plataforma foi modificada.

## Evidências visuais

Capturas do Filament real no Chromium com PHP Herd, tenant fictício isolado `ui-preview-dev010-tbdr6bqj`, desktop 1440 × 1000 e mobile 390 × 844. As imagens registram tipos fictícios de manômetro, termômetro e balança. A prévia de manômetro foi verificada inclusive com opções bar, psi e MPa. Largura do documento conferida nos dois tamanhos. A conta temporária utilizada nas capturas foi desativada ao final e sua credencial descartada.

| Tela | Desktop | Mobile |
|---|---|---|
| Listagem | [Desktop](desktop-listagem.png) | [Mobile](mobile-listagem.png) |
| Configuração | [Desktop](desktop-configuracao.png) | [Mobile](mobile-configuracao.png) |
| Prévia | [Desktop](desktop-previa.png) | [Mobile](mobile-previa.png) |

A homologação interativa também está disponível no tenant habitual Atlas, com três tipos fictícios e a permissão de configuração atribuída ao papel de demonstração existente. A senha da conta habitual foi preservada.

http://send.test/app/ui-preview-atlas/settings/asset-types

## Homologação pendente

Aprovação técnica e visual da DEV-010. Os exemplos ilustram a flexibilidade do recurso e não constituem schemas metrológicos homologados. A DEV-011 aguarda autorização específica.
