# Cadastros rápidos em formulários Filament

Use [RegistrationActions](../../app/Filament/Support/RegistrationActions.php) para oferecer **Cadastrar novo…** abaixo de um `Select` em uma página de formulário. O painel lateral usa os campos do cadastro de origem. **Salvar e selecionar** cria o registro permanente e atualiza a seleção. O vínculo com o documento depende da gravação do formulário principal. Descartar o documento preserva os cadastros já salvos.

Veja o [exemplo executável sem OS](../../tests/Feature/Filament/Fixtures/RegistrationForm.php) e o [uso em um repetidor da OS](../../app/Filament/Resources/WorkOrderResource.php). O exemplo de teste não cria rota ou item de menu.

O painel **Cadastrar novo cliente** grava somente os dados do cliente. **Telefones do cliente** usa o campo `phones` e a ação `RegisterFormOption::customer` ignora `new_contacts`. Para incluir uma pessoa e seus telefones, use **Cadastrar novo contato** no campo **Solicitante**. **Salvar e selecionar** vincula a pessoa ao cliente e a seleciona no formulário. Em **Novo atendimento** por solicitação, o solicitante é obrigatório. Ao escolher um cliente que já tem contatos ativos, a seleção é automática somente quando há uma opção.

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
| Equipamento básico | `asset($customerPath, $servicePath, $typePath)` | `assets($customerId, $serviceId)` | `assets.manage` |

Os métodos de ação recebem **caminhos relativos**. Os métodos de consulta recebem **IDs**. O caminho padrão do cliente é `customer_id`. Em um item de repetidor, `../../customer_id` aponta para o cliente do formulário. Para cadastrar o local de uma linha, use `$actions->location('../../customer_id')` no campo dessa linha.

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

Com `servicePath`, o painel aguarda a seleção do serviço e restringe os tipos compatíveis. `typePath` sugere um tipo já indicado, se compatível. Para listar tipos, use `compatibleTypes((int) $get('service_id'))`. O valor zero representa uma seleção pendente. Omitir `servicePath` e passar `null` como ID do serviço nas consultas permite todos os tipos ativos. Use essa combinação somente em fluxos que admitem equipamentos sem serviço. A OS exige serviço também no servidor.

## Segurança e responsabilidades

- O formulário de origem decide quem pode abrir a página, quais seleções são editáveis e quais registros podem ser consultados. As listas compartilhadas contemplam cadastros ativos do tenant. Se a página tiver acesso mais restrito, filtre também as opções e valide a restrição no servidor.
- [RegisterFormOption](../../app/Actions/Registrations/RegisterFormOption.php) chama `RegistrationContext::authorize()` dentro de `AuthorizationTransaction`. O contexto recebe o ator, a classe do cadastro, o ID do cliente e o do serviço quando aplicáveis. Use a Policy do formulário de origem e lance uma exceção em caso de recusa. Na edição, recarregue o registro do tenant com bloqueio, confirme a situação editável e confira vínculos fixos. Não confie em IDs enviados pelo navegador.
- [WorkOrderRegistration](../../app/Actions/WorkOrders/WorkOrderRegistration.php) exemplifica o contrato. Na OS, o contexto recebe `$schema->getRecord()`, protege o cliente do rascunho salvo e recusa alterações após a liberação. Cada novo fluxo deve fornecer seu próprio contexto.
- `ManageCustomers`, `SaveService` e `SaveAsset` mantêm as permissões de destino, validações, códigos automáticos e auditoria. Mantenha a validação final dos vínculos no salvamento do documento, inclusive para seleções manuais.
- O componente centraliza mensagens de sucesso, erros nos campos e confirmação de descarte. Evite repetir notificações ou abrir outro formulário dentro do painel. Edição e inativação ficam nos módulos de origem.

## Verificação

Execute `php artisan test --filter='RegistrationActionsTest|WorkOrderTest'`. Ao integrar um formulário, cubra permissão de origem e destino, cliente de outra empresa, seleção anterior preservada em caso de erro, troca de cliente e atualização da linha correta. Confira em desktop e celular o fechamento sem alterações e, com dados digitados, Cancelar, Escape, continuar editando e descartar apenas o cadastro.
