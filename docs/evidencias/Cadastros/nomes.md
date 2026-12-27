# Espaços iniciais nos nomes de cadastro

Verificação local em 26/12/2026 · RF-01 e RF-02 · RN-TEN-002/003 e RN-CLI-001/004.

Ao criar ou editar, [RegistrationNames](../../../app/Services/RegistrationNames.php) remove espaços e tabulações iniciais, inclusive espaços não separáveis colados de outro documento. A regra vale para nome completo, razão social, nome fantasia, contato, unidade e responsável local. Mantém espaços internos e observações. Um nome composto somente de espaços fica vazio e passa pela validação de obrigatoriedade do campo. O cadastro do proprietário mantém a limpeza das duas extremidades, agora também para espaços Unicode.

Os cadastros completos e rápidos usam a mesma validação no servidor. A tela de Empresa mostra o valor corrigido após salvar. Nenhum registro foi atualizado em lote e os documentos históricos permanecem intactos.

As autorizações permanecem em `customers.manage` (Cadastros), `company.manage` (Configurações da empresa) e na política de empresas da plataforma. Sem alteração no catálogo ou no banco.

## Validação local

- PHP 8.5.1, MySQL de testes e PHPUnit. Passaram 57 testes com 750 asserções nos arquivos abaixo, em `tests/Feature`.
  - Customers · `CustomerRegistryTest`, `CustomerInterfaceTest`, `CustomerPhonesTest`.
  - Filament · `RegistrationActionsTest`, `CompanyMasksBrowserTest`, `CompanyLocationTest`.
  - Platform · `PlatformAdministrationTest`, `DirectOwnerTest`.
  - Company · `CompanyReadinessTest`.
- Chrome com 1440 e 390 px em Empresa. Um CEP inválido preservou os nomes digitados. Após a correção e o salvamento, os nomes perderam apenas o espaço inicial e mantiveram os espaços internos. A saída sem alterações e a reabertura funcionaram.
- Pint nos arquivos PHP da mudança e `node --check tests/Browser/company-masks.cjs` passaram.
