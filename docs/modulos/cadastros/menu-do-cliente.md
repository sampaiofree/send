# Menu lateral da ficha do cliente

[Módulos](../README.md) · [Estado atual](../../planejamento/estado-atual.md) · [Evidências locais](../../evidencias/DEV-009A/README.md) · [Pendências](../../planejamento/pendencias.md)

**DEV-009A · CLI-02 · 24/12/2026 · Implementado localmente, aguardando homologação**

Ao abrir um cliente, a pessoa deve conseguir consultar os contatos, as instalações ou os equipamentos sem rolar a ficha inteira. O menu lateral do sistema passa a mostrar as seções daquele cliente. Ao voltar à lista, reaparecem a navegação geral e os resultados da busca anterior.

## Experiência da ficha

**Edição em 26/12/2026.** Na ficha, **Editar cadastro** abre à direita o mesmo [painel de edição da lista](../../evidencias/Cadastros/painel-cliente.md). A seção atual permanece selecionada. Salvar atualiza a ficha e o nome no menu, respeitando as seções autorizadas. Cancelar sem mudanças fecha o painel. Com mudanças, o sistema pede confirmação de descarte. Escape na confirmação ou **Continuar editando** preserva o preenchimento.

O painel mostra os contatos e as unidades adicionais em ordem alfabética, com opção de expandir após o terceiro item. Os botões **Gerenciar contatos** e **Gerenciar unidades** ficam abaixo das respectivas listas, com ícones de pessoas e de prédio. As duas colunas se empilham no celular. Os botões abrem as listas em outra aba para preservar a edição. A criação continua permitindo incluir pessoas e unidades no mesmo formulário.

Links diretos para `/customers/{record}/edit` continuam abrindo a [página de edição](../../evidencias/Cadastros/edicao-cliente.md) com **Dados cadastrais** ativo e proteção ao trocar de seção.

Na [ficha de demonstração](https://send.test/app/ui-preview-atlas/customers/69) observada em 24/12, as abas ficam abaixo dos dados, do endereço e das orientações do portal. A mudança retirou as abas inferiores e exibe uma seção por vez. Exemplo para um perfil com todos os acessos disponíveis na demonstração, com nome fictício.

```text
← Voltar aos clientes           Clientes / Oficina Horizonte / Contatos

CLIENTE                         Oficina Horizonte                  Ativo
Oficina Horizonte               Contatos                  + Adicionar contato
Ativo
                                Nome          Telefone     E-mail    ⋯
  Dados cadastrais
› Contatos
  Unidades e instalações
  Equipamentos e instrumentos
  Acesso ao portal
```

O seletor de empresa continua separado da identificação do cliente. A troca de menu vale para a ficha em Clientes. A área Cliente dentro de um Atendimento conserva a navegação do Atendimento. Cadastros rápidos e formulários de criação mantêm seus fluxos.

| Seção na lateral | Valor de `?aba=` | Conteúdo e ações |
|---|---|---|
| Dados cadastrais | `dados` | Entrada padrão com identificação, telefones, observações e endereço principal. Manter Editar cadastro e Mais ações no cabeçalho da ficha. |
| Contatos | `contatos` | Listagem de pessoas, cadastro e edição. Manter as ações autorizadas do portal no menu de cada pessoa. |
| Unidades e instalações | `unidades` | Listagem do cliente, incluindo embarcações. Cadastro e edição com tipo livre, nome e endereço opcional sempre aberto. Preservar valores legados. |
| Equipamentos e instrumentos | `equipamentos` | Listagem vinculada ao cliente. Permitir consulta e edição autorizadas. Criar equipamentos no atendimento salvo ou na importação de certificados. |
| Acesso ao portal | `portal` | Reaproveitar as orientações e o link Abrir portal do cliente. Adicionar Ir para contatos para gerenciar convites, escopo e revogações em um só lugar. |

**Fora desta entrega.** Atendimentos, Certificados e Histórico ficam como possibilidades futuras. Não exibir entradas vazias. O escopo também exclui mudanças no portal externo, nas regras de convite e nos documentos emitidos.

## Acesso e navegação

Manter `/app/{tenant}/customers/{record}` e gerar os links por `CustomerResource::getUrl('view', ...)`. Resolver primeiro a empresa e o cliente com escopo e autorização. Só então escolher a seção.

- Sem parâmetro, abrir Dados cadastrais. Uma opção desconhecida ou indisponível retorna aos dados da ficha autorizada, sem montar o componente restrito. Negar a própria ficha quando faltar acesso ao registro.
- Preservar links antigos do Filament. Na ausência de `aba`, traduzir `relation=0` para Contatos, `1` para Unidades e `2` para Equipamentos. Aplicar a mesma autorização e gerar os novos links apenas com `aba`.
- Abrir pela linha ou pela ação da lista deve guardar pesquisa, filtros de tipo e situação, ordenação e página. Guardar o estado por usuário e empresa na sessão, seguindo `ListServiceCases::dehydrate`. Voltar aos clientes e o link Clientes do caminho de navegação recuperam a mesma lista. Sem estado válido, abrir a lista padrão. Não receber URL de retorno livre.
- Recarregar, usar voltar e avançar do navegador ou salvar e cancelar a edição deve respeitar a seção de origem enquanto autorizada. Revalidar o destino após alterações de acesso.

| Operação protegida | Regra existente a preservar |
|---|---|
| Abrir a ficha e consultar contatos e unidades | `CustomerPolicy::view` com vínculo ativo na empresa do registro e `customers.manage`. |
| Editar, mudar situação ou gerenciar contatos e unidades | `CustomerPolicy::update` e validações de `ManageCustomers`. Conferir o vínculo do registro filho com o cliente em cada operação. |
| Consultar equipamentos | Acesso à ficha e `AssetPolicy::viewAny` com `assets.manage`. |
| Editar equipamento | Exigir `AssetPolicy::update` para o registro. O cadastro avulso fica indisponível mesmo para o proprietário. |
| Abrir a seção do portal e operar acessos em Contatos | `CustomerPolicy::managePortal`, incluindo `PortalAccess::available`. Preservar as condições de cada ação em `ManageCustomerPortal`. O portal permanece limitado às demonstrações habilitadas e sem bloqueio. |

As duas permissões pertencem a **Equipe e permissões → Perfis → Cadastros**. Sem novas chaves, alterações de perfis, migrations ou dependências previstas. O proprietário mantém o acesso integral dentro das condições da empresa e da operação.

## Plano de execução

1. **Backend.** Cobrir primeiro a matriz de acesso e os links legados. Em [ViewCustomer](../../../app/Filament/Resources/CustomerResource/Pages/ViewCustomer.php), resolver o conjunto autorizado de seções que alimenta menu e conteúdo. Usar as Policies e validar também as requisições Livewire e as Actions. Vincular as relações ao cliente resolvido no servidor. Preservar os escopos globais e rejeitar IDs adulterados. Integrar o retorno em ListCustomers e EditCustomer.
2. **Interface.** Registrar a navegação por requisição no [AppPanelProvider](../../../app/Providers/Filament/AppPanelProvider.php), seguindo [CaseNavigation](../../../app/Filament/Support/CaseNavigation.php). Usar os componentes nativos do Filament. Separar dados, endereço e orientações do portal em [CustomerResource](../../../app/Filament/Resources/CustomerResource.php). Montar somente o RelationManager da seção ativa e remover as abas do DOM. Evitar consultas às outras listas e contadores desnecessários.
3. **Integração e revisão.** Conferir que URL, item ativo, título e conteúdo concordam. Manter nome legível com quebra de linha, situação textual atualizada após ativação ou desativação, foco visível e indicação de carregamento. No celular, usar o menu recolhível e manter cliente e seção identificáveis com o menu fechado. Preservar painéis laterais de ações simples, confirmações e o descarte compartilhado de alterações.
4. **Entrega local.** Consultar os [resultados e limites dos testes](../../evidencias/DEV-009A/README.md) antes da homologação.

## Critérios de aceite e verificação

A matriz orienta a verificação local e a homologação pela SEND.

| ID | Cenário | Resultado esperado |
|---|---|---|
| 01 | Abrir pela linha e pela ação Abrir, trocar de seção e voltar à lista | Dados por padrão, uma única seção visível, menu geral restaurado e resultados preservados. |
| 02 | Usar links diretos e antigos, recarregar, avançar, voltar, editar e cancelar | Conteúdo e seleção sincronizados. Uma seção inválida volta aos dados e a edição retorna à origem. |
| 03 | Comparar proprietário, apenas Clientes, apenas Equipamentos e perfil sem ambos | Apenas Clientes não vê equipamentos. Apenas Equipamentos e perfil sem ambos não abrem a ficha. Repetir com URL direta e permissão retirada durante a sessão. |
| 04 | Trocar empresa, cliente ou ID filho em URL e requisição Livewire | Sem leitura cruzada entre empresas ou alteração de filho de outro cliente da mesma empresa. Sem reaproveitar filtros de outra empresa. |
| 05 | Desativar o cliente e testar portal habilitado, bloqueado e indisponível | Situação atualizada, vínculos preservados e criação de equipamento indisponível na ficha para clientes ativos e inativos. Sem seção ou ações do portal quando indisponível. |
| 06 | Testar desktop, celular, teclado, nome longo e listas vazias | Menu acessível, foco visível, sem corte de ações ou abas duplicadas. Atendimento e navegação global preservados. |
| 07 | Validar, salvar e descartar mudanças, inclusive em navegação lenta | Erros junto aos campos, dados preservados em falha, painel fechado e lista atualizada no sucesso. Escape ou Continuar editando preservam dados. Descartar gera uma só confirmação. Sem alerta na saída sem mudanças. |
| 08 | Inspecionar consultas com vários registros | Somente a lista ativa carrega, sem consultas por linha ou dados protegidos de outras seções. |

**Regressão prevista.** Ampliar CustomerInterfaceTest, CustomerPhonesTest, PortalIdentityTest e AssetTest. Executar em MySQL de testes, conferir Pint e build, e cobrir os fluxos no navegador incluindo UX-16. Rodar PermissionGroupsTest caso o catálogo ou as categorias mudem.

**Referências.** [PRD](../../produto/PRD_1.md) RF-02, RF-03, CA-01 e CA-13 · [BRD](../../produto/BRD_2.md) RN-CLI-001 a 004 e RN-INS-001 a 008 · [Mapa CLI-01 a CLI-03](../../ux/Mapa_Telas_Navegacao_MVP.md) · [Portal multiusuário](../portal/SEND-PRD-Portal-do-Cliente-Multiusuario-v1.0.md) · [Arquitetura, seção 7.2](../../engenharia/Arquitetura_Laravel_MVP.md).
