# Cadastros rápidos em formulários Filament

[Documentação](../README.md) · [Fluxo por empresa](../planejamento/estado-atual.md) · [Evidências de cadastros](../evidencias/Cadastros/README.md) · Revisão de 27/12/2026

Use [RegistrationActions](../../app/Filament/Support/RegistrationActions.php) para oferecer **Cadastrar novo…** abaixo de um `Select` em uma página de formulário. O painel lateral usa os campos do cadastro de origem. **Salvar e selecionar** cria o registro permanente e atualiza a seleção. O vínculo com o documento depende da gravação do formulário principal. Descartar o documento preserva os cadastros já salvos.

**Equipamento no atendimento (RN-ATV-008).** Exibir **Cadastrar e adicionar ao atendimento** somente em ficha salva e autorizada. [SaveAsset](../../app/Actions/Assets/SaveAsset.php) revalida a origem e o cliente, grava o ativo e usa [IdentifyCaseEquipment](../../app/Actions/ServiceCases/IdentifyCaseEquipment.php) na mesma transação. Descartar o formulário anterior preserva a identificação confirmada. Vínculo com serviço, recebimento e execução requerem confirmação própria. Um formulário genérico não pode criar equipamentos.

**[Especificações no cadastro](../evidencias/DEV-011/cadastro-tecnico/README.md) · RN-ATV-002/004/005.** Em atendimento salvo, `AssetResource::basicForm` usa `RegistrationSpecifications` para mostrar os campos da versão do tipo escolhido, inclusive na seleção automática e no retorno de um tipo novo. Com valores preenchidos, enviar a versão exibida. `SaveAsset` confere a versão atual sob bloqueio, valida os valores e mantém a identificação do equipamento na mesma transação. Sem valores, o formulário permite usar a versão atual. A troca de tipo com dados exige confirmação antes de limpar os valores técnicos. A edição autorizada inclui as especificações da versão vinculada e um único salvamento. O cadastro do acervo continua sem esse grupo.

Os números decimais aceitam vírgula ou ponto na entrada manual. A normalização preserva as casas informadas. A validação das cópias documentais continua usando o formato armazenado. A seleção do novo ativo na solicitação sugere os valores compatíveis sem vincular as alterações do pedido ao cadastro permanente.

Em **Equipamentos do serviço**, passar a `RegistrationActions::asset()` os IDs de serviço e tipo da linha salva. Reservar `belowContent()` para a ação e `belowLabel()` para a orientação. No Filament, `helperText()` substituiria a ação em `belowContent()`.

Veja o [exemplo executável sem OS](../../tests/Feature/Filament/Fixtures/RegistrationForm.php) e o [uso em um repetidor da OS](../../app/Filament/Resources/WorkOrderResource.php). O exemplo de teste não cria rota ou item de menu.

O painel **Cadastrar novo cliente** grava somente os dados do cliente. **Telefones do cliente** usa o campo `phones` e a ação `RegisterFormOption::customer` ignora `new_contacts`. Para incluir uma pessoa e seus telefones, use **Cadastrar novo contato** no campo **Solicitante**. **Salvar e selecionar** vincula a pessoa ao cliente e a seleciona no formulário. Em **Novo atendimento** por solicitação, o solicitante é obrigatório. Ao escolher um cliente que já tem contatos ativos, a seleção é automática somente quando há uma opção.

No acervo, [ArchiveRegistration](../../app/Actions/Certificates/ArchiveRegistration.php) exige `certificates.import_existing` e limita as opções a equipamento (`assets.manage`) ou unidade (`customers.manage`) do cliente ativo. O atalho **Cadastrar contato** usa [RegisterArchiveContact](../../app/Actions/Certificates/RegisterArchiveContact.php) com `customers.manage`, e-mail individual e uma conferência da seleção original. Salvar atualiza os destinatários do formulário. O vínculo individual aguarda a importação. Na vinculação posterior, o cliente é o do certificado. A seleção não descarta o PDF, a data nem a reserva do QR.

**Unidade ou instalação.** O atalho usa o mesmo formulário do cliente, com tipo livre e nome obrigatórios. A seção de endereço permanece aberta e todos os seus campos são opcionais. No equipamento, o complemento é texto livre. O [campo de tipo](../../resources/views/filament/customers/location-type.blade.php) oferece uma seta permanente para abrir a lista. A digitação filtra localmente os tipos comuns e até 100 tipos distintos da empresa ativa, ignorando maiúsculas e acentos. A opção escolhida ou o texto livre segue no mesmo campo obrigatório de até 160 caracteres (RN-INS-003).

## Como adicionar um atalho

1. Implemente [RegistrationContext](../../app/Actions/Registrations/RegistrationContext.php) para o formulário que abre o painel. A seção de segurança abaixo explica as verificações.
2. Crie uma instância de `RegistrationActions` por formulário dentro de `form()`. Use a mesma instância nas opções e ações de todas as linhas. As consultas compartilhadas duram uma requisição. Não registre a instância como singleton nem a armazene no estado público do Livewire.
3. Passe a ação a `belowContent()`. Use `live()` nos campos que controlam os demais. Ao trocar o cliente, limpe ou recalcule todos os vínculos que dependem dele, inclusive os dos itens.

O exemplo usa uma variável `$context` que implementa `RegistrationContext`. Os nomes dos campos são livres.

```php
use App\Filament\Support\RegistrationActions;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

$actions = new RegistrationActions($context);

return $schema->components([
    Select::make('company')->label('Cliente')->searchable()->live()
        ->options(fn () => $actions->customers())
        ->belowContent($actions->customer())
        ->afterStateUpdated(fn (Set $set) => $set('site', null)),

    Select::make('site')->label('Instalação')->searchable()
        ->disabled(fn (Get $get) => ! $get('company'))
        ->options(fn (Get $get) => $actions->locations($get('company')))
        ->belowContent($actions->location(customerPath: 'company')),
]);
```

O painel atualiza o próprio campo e dispara `afterStateUpdated`. Um `Select` simples recebe o ID criado. Um campo com `->multiple()` conserva a seleção atual e acrescenta o novo ID. Use opções dinâmicas para que o novo registro apareça imediatamente.

| Cadastro | Ação | Opções | Permissão do cadastro |
|---|---|---|---|
| Cliente | `customer()` | `customers()` | `customers.manage` |
| Contato | `contact($customerPath)` | `contacts($customerId)` | Atualizar o cliente ativo |
| Endereço ou instalação | `location($customerPath)` | `locations($customerId)` | Atualizar o cliente ativo |
| Serviço ativo | `service()` | `services()->pluck('name', 'id')` | `services.manage` |
| Tipo de equipamento | `assetType($customerId, $service)` | `compatibleTypes($serviceId)` | `asset_types.manage` |
| Categoria de serviço | `serviceCategory()` | Categorias ativas | `services.manage` |
| Equipamento básico | `asset($customerPath, $servicePath, $typePath)` | `assets($customerId, $serviceId)` | `assets.manage` |

### Permissão do formulário de origem

Na solicitação, `service()` exige **Cadastros → Gerenciar o catálogo de serviços** (`services.manage`). O serviço pertence à empresa. Cada atalho exige a autorização do formulário de origem e a do cadastro de destino.

| Origem | Verificação no servidor |
|---|---|
| [Solicitação](../../app/Actions/CustomerRequests/RequestRegistration.php) | Para nova solicitação, confere `create`. Em registro salvo, o serviço admite `update` ou `convert`. Os demais atalhos exigem `update` e o mesmo cliente, sem criar outro cliente no lugar do já vinculado. |
| [Proposta](../../app/Actions/Proposals/ProposalRegistration.php) | Exige `create` na abertura. Em proposta salva, exige `revise` quando a navegação centralizada está ativa e não há rascunho, ou `update` nos demais casos. O cliente permanece fixo. |
| [OS](../../app/Actions/WorkOrders/WorkOrderRegistration.php) | Revalida o planejamento e o cliente. O cadastro de equipamento nessa origem depende de serviço selecionado. |

O acesso para cadastrar um serviço durante a conversão não autoriza reescrever a solicitação concluída. Em empresa com Atendimento ativo, os ajustes posteriores pertencem ao rascunho da proposta. A ação separada de [precificação de pedido encaminhado](../../app/Actions/CustomerRequests/ManageCustomerRequests.php) permanece no fluxo anterior.

Na solicitação e na proposta da ficha, sugerir **Tipos específicos** com o tipo ativo do equipamento ou o tipo indicado no item. Manter esse tipo entre os selecionados ou escolher **Todos os tipos**. Sem tipo ou ativo, iniciar em **Todos os tipos** e oferecer todos os serviços ativos. Sugerir o tipo único de um serviço específico apenas quando a identificação for obrigatória na execução. O cadastro completo e o rápido compartilham os controles. Oferecer somente cadastros compatíveis para reutilização. A seleção do serviço recém-criado segue as mesmas regras de uma troca manual, inclusive para modalidade, local e limpeza do valor negociado. A permissão de catálogo não libera os valores comerciais dos itens.

O cadastro rápido reutiliza [ServiceResource::serviceForm](../../app/Filament/Resources/ServiceResource.php). Em **Preços sugeridos por classificação**, a unidade de cobrança é comum aos três campos opcionais `prices.accredited`, `prices.non_accredited` e `prices.not_applicable`. Campo vazio deixa a classificação sem sugestão. Zero é um preço válido. O padrão é opcional e define a seleção inicial dos novos itens. A validação de [SaveService](../../app/Actions/Services/SaveService.php) devolve erros por campo, inclusive no painel aberto pela linha.

Na aba **Equipamentos e serviços** da solicitação, `assetType($customerId)` recebe o ID do cliente do registro salvo para validar a origem. O tipo pertence à empresa. O [cadastro rápido de tipo](../evidencias/DEV-029A.2/cadastro-rapido/README.md) reutiliza `AssetTypeResource::assetTypeForm` com `quick: true`. Após o nome, é possível adicionar uma descrição e campos técnicos com os mesmos controles do cadastro completo. A prévia e o motivo da alteração ficam na página completa.

`RegisterFormOption::assetType` valida a origem e envia as definições opcionais para `SaveAssetType`, que cria um tipo ativo e sua primeira versão na mesma transação. A configuração aceita até 100 campos. As chaves novas são geradas pelo servidor. Uma falha de validação mantém aberto o painel para correção. **Salvar e selecionar** atualiza as opções da linha. Na solicitação, **Dados do equipamento** inclui Fabricante e Modelo e todas as **Especificações técnicas** da versão selecionada, em um grupo aberto. Exigir um campo na conferência e aprovação não torna seu preenchimento obrigatório no atendimento. Reutilizar um tipo existente mantém sua versão sem alterações.

Em **Equipamento**, o campo de tipo oferece o mesmo atalho, inclusive no painel aberto por outro formulário. Na proposta avulsa e na OS, passe o caminho `service: 'service_id'` na linha ou o ID do serviço no painel do equipamento. O link aparece quando o serviço aceita todos os tipos e a gravação revalida essa condição. No cadastro de **Serviço**, **Todos os tipos** aceita o catálogo vazio. O atalho **Cadastrar tipo de equipamento** exige `services.manage` e `asset_types.manage` em **Cadastros**. Em **Todos os tipos**, selecionar um tipo novo ou reaproveitar uma sugestão muda a compatibilidade para **Tipos específicos** e mantém o tipo exigido pelo item de origem. Em **Tipos específicos**, o seletor múltiplo acrescenta o tipo aos já selecionados. O vínculo depende de salvar o serviço.

Para combinar uma ação e uma orientação no mesmo campo, passe ambas em um único `belowContent([...])`. Uma chamada posterior a `helperText()` substitui o conteúdo anterior.

As ações de contato, instalação e equipamento aceitam **caminhos relativos**. Em localização de equipamento com cliente fixo, `location()` e `sector()` recebem o ID desse cliente. Os métodos de consulta recebem **IDs**. O caminho padrão do cliente é `customer_id`. Em um item de repetidor, `../../customer_id` aponta para o cliente do formulário. Para cadastrar o local de uma linha, use `$actions->location('../../customer_id')` no campo dessa linha.

### Equipamentos com serviço definido no item

```php
Select::make('asset_ids')->label('Equipamentos')->multiple()->searchable()
    ->options(fn (Get $get) => $actions->assets(
        $get('../../customer_id'),
        (int) $get('service_id'),
    ))
    ->belowContent($actions->asset(
        customerPath: '../../customer_id',
        servicePath: 'service_id',
        typePath: 'asset_type_id',
    ));
```

Com `servicePath`, o painel aguarda a seleção do serviço e restringe os tipos compatíveis. `typePath` sugere um tipo já indicado, se compatível. Para listar tipos, use `compatibleTypes((int) $get('service_id'))`. O valor zero representa uma seleção pendente. Omitir `servicePath` e passar `null` como ID do serviço nas consultas permite todos os tipos ativos. Use essa combinação somente em fluxos que admitem equipamentos sem serviço. Na ficha de Atendimento, a solicitação e a proposta vinculada permitem selecionar ou cadastrar o equipamento primeiro. O cliente é o do registro salvo. O painel compartilhado [CaseItemFields](../../app/Filament/Support/CaseItemFields.php) usa o catálogo ativo e a compatibilidade do tipo para restringir o serviço. A seleção automática passa pelos mesmos callbacks da escolha manual. A OS exige serviço também no servidor.

## Busca e verificação de duplicidade

[CatalogFields](../../app/Filament/Support/CatalogFields.php) integra o aviso e a confirmação aos formulários principais e rápidos. A consulta aguarda 450 ms após a digitação. A busca de um seletor usa as opções autorizadas do próprio campo. A solicitação também fixa o cliente salvo na pesquisa de equipamento.

[CatalogSearch](../../app/Services/Catalog/CatalogSearch.php) compara palavras sem distinção de caixa, acentuação, pontuação e preposições de ligação. Nomes equivalentes por ordem de palavras ou espaços exigem confirmação. Pequenos erros de digitação e palavras em comum geram sugestões. A categoria, a modalidade e os tipos compatíveis ajudam a ordenar serviços. A descrição ajuda a desempatar tipos. Em equipamentos, TAG ou série coincidente tem prioridade sobre semelhança de nome ou de fabricante e modelo no mesmo tipo.

[DuplicateCheck](../../app/Services/Catalog/DuplicateCheck.php) mantém até cinco sugestões e lê os campos de comparação em lotes. O MySQL compara TAG e série dentro do cliente. As quatro ações de gravação verificam novamente as coincidências na transação da empresa. A auditoria guarda `duplicates_confirmed` e até cinco IDs em `duplicate_ids` para uma confirmação. Alterações de um cadastro de catálogo sem mudança do nome dispensam nova confirmação.

A opção de reaproveitar um cadastro existente cobre serviço, categoria de serviço, tipo de equipamento e equipamento. `RegisterFormOption::existing` revalida a origem, a permissão do cadastro, a situação e os vínculos da opção. A ação de reaproveitar usa os mesmos eventos da seleção manual. Na seleção múltipla evita inserir o mesmo ID duas vezes. Não grava o formulário de origem nem altera o cadastro existente.

## Segurança e responsabilidades

- O formulário de origem decide quem pode abrir a página, quais seleções são editáveis e quais registros podem ser consultados. As listas compartilhadas contemplam cadastros ativos do tenant. Se a página tiver acesso mais restrito, filtre também as opções e valide a restrição no servidor.
- [RegisterFormOption](../../app/Actions/Registrations/RegisterFormOption.php) chama `RegistrationContext::authorize()` dentro de `AuthorizationTransaction`. O contexto recebe o ator, a classe do cadastro, o ID do cliente e o do serviço quando aplicáveis. Use a Policy do formulário de origem e lance uma exceção em caso de recusa. Na edição, recarregue o registro do tenant com bloqueio, confirme a situação editável e confira vínculos fixos. Não confie em IDs enviados pelo navegador.
- [WorkOrderRegistration](../../app/Actions/WorkOrders/WorkOrderRegistration.php) exemplifica o contrato. Na OS, o contexto recebe `$schema->getRecord()`, protege o cliente do rascunho salvo e recusa alterações após a liberação. Cada novo fluxo deve fornecer seu próprio contexto.
- [CatalogRegistration](../../app/Actions/Registrations/CatalogRegistration.php) revalida o formulário que abriu o cadastro, inclusive quando ele próprio foi aberto pela solicitação, proposta, OS, custódia ou execução. O cliente fixo continua protegido. Os atalhos reutilizam permissões da categoria **Cadastros**.
- `ManageCustomers`, `SaveService`, `SaveServiceCategory`, `SaveAssetType`, `ManageLocationCatalog` e `SaveAsset` mantêm as permissões de destino, validações, códigos automáticos e auditoria. Mantenha a validação final dos vínculos no salvamento do documento, inclusive para seleções manuais.
- O componente centraliza mensagens de sucesso, erros nos campos e confirmação de descarte. Cada atalho abre um painel curto e devolve a seleção ao campo de origem. Preserve os valores já digitados e mostre apenas uma notificação por gravação. Edição e inativação ficam nos módulos de origem.

## Verificação

O [teste de busca](../../tests/Unit/CatalogSearchTest.php) cobre a comparação dos nomes. A [verificação de serviços](../../tests/Feature/Services/ServiceCatalogTest.php) inclui confirmação auditada de duplicidade e preços por classificação. A [integração comercial](../../tests/Feature/Proposals/CommercialIntegrationTest.php) cobre a criação de equipamento antes do serviço na proposta vinculada. Conferir os resultados da busca e o tempo de resposta com volume representativo antes da homologação.

Execute `php artisan test --filter='RegistrationActionsTest|WorkOrderTest'`. Ao integrar um formulário, cubra permissão de origem e destino, cliente de outra empresa, seleção anterior preservada em caso de erro, troca de cliente e atualização da linha correta. Confira em desktop e celular o fechamento sem alterações e, com dados digitados, Cancelar, Escape, continuar editando e descartar apenas o cadastro.
