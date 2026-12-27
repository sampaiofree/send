# AUD-01 · Leitura do histórico de auditoria

**Verificação local em 26/12/2026** com dados fictícios. A homologação da linguagem com a SEND segue no [roteiro por área](../../planejamento/homologacao.md).

## O que aparece em Configurações → Auditoria

O [catálogo](../../../app/Filament/Support/AuditCatalog.php) identifica 181 eventos e 47 tipos de registro. A tela aplica os textos durante a leitura, inclusive aos eventos anteriores. Quando um código não está no catálogo, a tela mantém o identificador original e omite a explicação. O registro de auditoria permanece inalterado.

- **OS aberta para planejamento** indica que a pessoa assumiu a coordenação inicial. **Ordem de serviço liberada** identifica a numeração e a autorização para executar.
- **Link da proposta consultado** indica que a equipe obteve o link. Esse evento não comprova leitura pelo cliente.
- A busca considera textos em português, códigos, responsável e identificadores de registro como `#42`. Os filtros de evento e registro usam os nomes do catálogo e as opções da empresa ativa.
- **Detalhes** mostra data e hora no fuso da empresa, origem, responsável, categoria e registro. Quando disponíveis, as [alterações](../../../app/Filament/Support/AuditChanges.php) indicam os valores conhecidos de cada lado da mudança. Envios de proposta e testes de integração exibem o resultado reconhecido. A interface omite o contexto bruto, motivos internos e campos desconhecidos.
- **Informações técnicas** começa recolhida e reúne código do evento, tipo de registro e identificador do evento.

A [página](../../../app/Filament/Pages/AuditHistory.php) continua somente para consulta e usa `audit.view` em **Administração e equipe**. O acesso à lista, aos filtros e aos detalhes respeita a empresa ativa. Sem migração ou nova permissão. Referências de produto e segurança em RF-15, RN-AUD-001 a 003, RN-AUD-007 e RN-AUD-008.

## Capturas no Chrome

| Largura | Lista | Painel lateral |
|---|---|---|
| 1440 px | [Computador](lista-1440.png) | [Detalhes](detalhes-1440.png) |
| 768 px | [Tablet](lista-768.png) | [Detalhes](detalhes-768.png) |
| 390 px | [Celular](lista-390.png) | [Detalhes](detalhes-390.png) |

## Validação

PHP 8.5.1, MySQL de testes e Chrome local. O [teste de consulta](../../../tests/Feature/Filament/AuditHistoryTest.php) cobre filtros, busca, isolamento, valores traduzidos e omissão de dados internos. O [teste de navegador](../../../tests/Feature/Filament/AuditHistoryBrowserTest.php) usa Livewire e [Puppeteer](../../../tests/Browser/audit-history.cjs) para conferir largura, leitura, abertura com Enter, expansão de Informações técnicas e fechamento com Escape. Para reproduzir as capturas, definir `SEND_AUDIT_SCREENSHOTS` com uma pasta existente e `PDF_CHROME_PATH` com o executável do Chrome local.

```sh
npm run build
vendor/bin/pint --test app/Filament/Pages/AuditHistory.php app/Filament/Support/AuditCatalog.php app/Filament/Support/AuditChanges.php tests/Feature/Filament/AuditHistory*php
php -d memory_limit=512M vendor/bin/phpunit tests/Feature/Files/AuditAndJobTest.php tests/Feature/Filament/AuditHistoryTest.php tests/Unit/PermissionGroupsTest.php tests/Feature/Authorization/ActingModeTest.php tests/Feature/Filament/AuditHistoryBrowserTest.php
```

Build e Pint concluídos com sucesso. A execução conjunta passou em 18 testes com 170 asserções. O limite de memória de 512 MB valeu apenas para o processo de teste.
