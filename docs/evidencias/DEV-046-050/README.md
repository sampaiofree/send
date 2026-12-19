# DEV-046–050 — instalações, setores e localização

Implementação local de 19/12/2026, aguardando homologação funcional. Aplicam-se RN-INS-001–008, RN-SET-001–009, RN-MOV-001–008, RN-LOC-001–004, CT-INS/SET/MOV/LOC/CER/SEC/LEG/POR do BRD.

| Tarefa | Entrega |
| --- | --- |
| DEV-046 | Catálogo de tipos por tenant, dados opcionais de embarcação/contato, compatibilidade com códigos LOC legados e endereço principal. |
| DEV-047 | Catálogo setorial compartilhado por tipo, vínculos individuais, seleção nos equipamentos e cadastros rápidos, inativação e reativação. |
| DEV-048 | Movimentação individual pela edição cadastral e em massa na listagem, origem/destino congelados, motivo opcional, autor e auditoria transacional. |
| DEV-049 | Local padrão e individual explícito, herança, laboratório próprio, instalação ou local livre, local efetivo e divergência conciliável por item. |
| DEV-050 | Snapshots na ocorrência e no rascunho documental; correção justificada em rascunho e versões PDF v3/v4 com rótulos Navio/Unidade, endereço e localização. |

## Validação local

- PHP 8.5.1 (Herd), MySQL 8.4.13. Composer validate e check-platform-reqs --lock aprovados, sem alteração do lockfile.
- Migração incremental aplicada em send_test e send_dev. Consulta no send_dev confirmou zero localizações sem referência ao tipo. Renderizadores v1, v2, v3 e v4 passaram na validação do checksum persistido.
- Suite PHPUnit no send_test, Chrome instalado localmente e limite de memória de 512 MB: 233 testes, 2.822 assertions, zero falhas e uma verificação Redis opcional ignorada. A execução anterior com limite de 128 MB atingiu o limite do PHP, sem concluir.
- Verificação Redis isolada com PDF_TEST_REDIS=true e PORT 6380: 1 teste, 15 assertions, processamento de três jobs e repetição idempotente.
- Regressão direcionada após os últimos ajustes: 7 testes, 131 assertions, incluindo catálogo, cadastro rápido, movimentação em massa, custódia, localização planejada/efetiva, snapshots e PDF publicado, descarte no navegador desktop/mobile.
- Verificação adicional de integração comercial, permissões, cadastro contextual e navegação: 13 testes, 211 assertions. Última verificação do catálogo e ações da interface: 1 teste, 57 assertions.
- Build Vite aprovado. Pint verificado nos arquivos da entrega. A suíte inclui os testes já presentes de autorização, isolamento, portal, aprovação, publicação e concorrência.

## Decisões e homologação

Os tipos e setores inativos preservam todas as associações anteriores. A criação rápida exige sectors.create ou a permissão administrativa location_catalog.manage. O tipo genérico Instalação foi preservado para compatibilidade com facility. A localização de execução é independente da custódia e do cadastro permanente. Diferença identificável exige motivo e conciliação, sem impor revisão da OS; a publicação do item afetado aguarda avaliação autorizada. PV-01 permanece pendente para uso oficial.

Os modelos de referência estão no Google Drive da SEND, inclusive nas planilhas de calibração. Esta entrega evolui exclusivamente o modelo de demonstração versionado. As referências deverão orientar o desenvolvimento dos modelos nativos acreditado e não acreditado. PV-04/G04 aguardam a validação e homologação oficial. A inspeção funcional das novas telas do catálogo com os usuários-chave mantém-se pendente. As versões e documentos publicados anteriores permanecem preservados. O portal mantém as regras atuais e o controle multiusuário permanece futuro.
