# Editar cadastro na ficha do cliente

26/12/2026 · DEV-009A · CLI-02 e CLI-03 · RF-02 · RN-CLI-001 a 004 · CA-01 · UX-16

[Computador, 1440 px](painel-cliente-1440.png) · [Celular, 390 px](painel-cliente-390.png) · [Menu da ficha](../../modulos/cadastros/menu-do-cliente.md)

## Comportamento

Em qualquer seção autorizada da ficha, **Editar cadastro** abre o painel pela direita. A seção continua selecionada. **Cancelar** fecha diretamente se os campos estiverem intactos. Com mudanças, **Continuar editando** e Escape na confirmação preservam o texto. **Descartar alterações** fecha a edição. **Salvar cliente** recarrega a seção de origem para atualizar os dados, o título e o menu. A gravação na lista continua preservando a pesquisa e os filtros.

A lista e a ficha usam [HasCustomerDrawer](../../../app/Filament/Resources/CustomerResource/Pages/HasCustomerDrawer.php) e a proteção de [HasRegistrationDrawer](../../../app/Filament/Support/HasRegistrationDrawer.php). Os atalhos para contatos e unidades abrem em outra aba. A [página de edição anterior](edicao-cliente.md) permanece disponível por link direto.

## Acesso e verificação local

A abertura e a gravação usam a permissão `customers.manage` em **Equipe e permissões → Perfis → Cadastros**. A ficha usa o registro resolvido pelo servidor. [ManageCustomers](../../../app/Actions/Customers/ManageCustomers.php) revalida a empresa e a autorização de atualização. Sem alteração no catálogo, nas políticas, nas dependências ou no esquema.

- [CustomerInterfaceTest](../../../tests/Feature/Customers/CustomerInterfaceTest.php) verifica o preenchimento, o erro no telefone, a correção, a gravação na seção de origem e a preservação dos vínculos mesmo com campos adulterados. Inclui revogação de permissão e proprietário em acesso total e restrito. A troca PF/PJ com endereço preenchido usa o formulário da lista com empresa ativa, pois o campo CEP depende desse contexto.
- [PostalCodeTest](../../../tests/Feature/Filament/PostalCodeTest.php) e [cenário no Chrome](../../../tests/Browser/customer-postal-code.cjs) percorrem criação, edição por link direto e edição na ficha. O navegador verifica abertura com Enter, posição do painel, máscaras, atalhos, cancelamento, confirmação, erro de e-mail, salvamento e nome atualizado na ficha e no menu. Usa dados fictícios, respostas locais do Laravel e consulta de CEP simulada.

Em PHP 8.5.1, MySQL 8.4 de testes e Chrome local, passaram **77 testes com 1.329 asserções**. A execução conjunta usou `php -d memory_limit=512M vendor/bin/phpunit` e atingiu 133 MB. A tentativa inicial excedeu os 128 MB padrão. A seleção incluiu os seguintes testes.

- Clientes — CustomerInterfaceTest, CustomerNavigationTest, CustomerMasksTest, CustomerPhonesTest, CustomerRegistryTest e PortalIdentityTest.
- Painéis compartilhados — PostalCodeTest, AssetTest e ArchiveImportDrawerTest.
- Unidade — PermissionGroupsTest, CustomerSectionsTest e SimplifiedInterfaceTest.

Passaram também `composer validate`, `composer check-platform-reqs --lock`, `vendor/bin/pint --test` nos nove arquivos PHP da mudança, `node --check tests/Browser/customer-postal-code.cjs`, `git diff --check` nos arquivos rastreados da mudança e `npm run build`.

O aceite pela SEND continua no [roteiro de homologação](../../planejamento/homologacao.md).

## Botões de contatos e unidades

27/12/2026 · CLI-01 a CLI-03 · RF-02 · RN-CLI-001/002 · UX-16

[Desktop, 1366 px](botoes-cliente-1366.png) · [Celular, 390 px](botoes-cliente-390.png)

Em **Clientes → Editar**, cada lista tem um botão secundário com ícone abaixo dos nomes ou da mensagem de lista vazia. O mesmo formulário atende à ficha. Mantida a permissão `customers.manage` em **Cadastros**.

O [teste de navegador](../../../tests/Browser/contact-access.cjs) abriu o painel pela linha de um cliente fictício com um contato e nenhuma unidade adicional. Conferiu rótulos sem quebra, ícones, alinhamento no desktop, empilhamento no celular e foco com Tab. O teste de interface conferiu os links em nova aba para o cliente selecionado, a exclusão do endereço principal da lista de unidades e a preservação do rascunho sem gravar.

A seleção de CustomerInterfaceTest, CustomerNavigationTest, PostalCodeTest e PermissionGroupsTest passou com **33 testes e 601 asserções** no PHP 8.5.1, MySQL 8.4 de testes e Chrome local. Passaram também Composer validate, requisitos do lock, Pint nos três arquivos PHP alterados, `node --check tests/Browser/contact-access.cjs`, `npm run build` e `git diff --check` nos arquivos rastreados da mudança. Homologação da SEND pendente.
