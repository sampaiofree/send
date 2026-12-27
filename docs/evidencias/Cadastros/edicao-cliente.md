# Edição e máscaras na ficha do cliente

26/12/2026 · Verificação local · RF-01 a RF-03 · CLI-01 a CLI-03 · DEV-009A · RN-CLI-001 a 004 · UX-16

[Computador, 1440 px](edicao-1440.png) · [Celular, 390 px](edicao-390.png) · [Menu da ficha](../../modulos/cadastros/menu-do-cliente.md)

## Navegação

Ao abrir **Editar cadastro**, a lateral mantém o cliente, a situação e as seções autorizadas. **Dados cadastrais** indica o conteúdo atual. Salvar e cancelar respeitam a seção de origem enquanto o acesso continuar válido. O link **Voltar aos clientes** recupera a lista filtrada.

A criação mantém os formulários para incluir contatos e unidades. A edição exibe os nomes cadastrados em ordem alfabética, com opção de mostrar mais após o terceiro. O endereço principal tem seção própria. **Gerenciar contatos** e **Gerenciar unidades** abrem as listas completas. Na edição rápida da listagem, os links abrem em outra aba para preservar o painel.

## Revisão dos campos

| Entrada | Comportamento |
|---|---|
| Cliente, contatos e unidades | [Campos compartilhados](../../../app/Filament/Support/RegistrationFields.php) nas páginas, nos painéis e nos atalhos de cadastro. CPF e CNPJ usam pontuação de acordo com o tipo de pessoa. A troca de tipo mantém o texto para correção. Os documentos continuam opcionais. Novos documentos de cliente usam dígitos. O formulário preserva CNPJs alfanuméricos anteriores. |
| Telefones | País independente por número. Formatação brasileira com DDD para fixo e celular e colagem com +55. Validação por país e verificação de duplicatas nos telefones do cliente e das pessoas. A unidade mantém seu campo avulso, com suporte ao prefixo internacional. |
| Endereços | CEP brasileiro com hífen e consulta preservada. Novos valores são salvos com oito dígitos. País estrangeiro aceita o código postal local. |
| E-mail | Exemplo e erro de formato no campo ao salvar. Nos cadastros, conferir o domínio informado sem consultar a caixa postal. Autenticação, convites e integrações já têm entrada própria de e-mail. |
| Empresa e administração da plataforma | O painel administrativo passa a validar o cadastro pelo mesmo serviço de Empresa, inclusive dígitos verificadores do CNPJ. A máscara admite CNPJ alfanumérico. A inscrição estadual depende da UF quando informada. |
| Propostas e certificados | Destino manual de proposta com campo de e-mail ou telefone com + e DDI explícitos. O cadastro de contato no acesso ao certificado reutiliza o campo de e-mail. Mantidas as regras de confirmação e autorização. |

As máscaras atuam na digitação e na colagem. Valores excedentes colados ficam disponíveis para correção. A apresentação inicial preserva o estado salvo do Livewire. A atualização não realiza correção em lote e não altera documentos emitidos.

## Permissões

Permanecem `customers.manage` e `assets.manage` em **Cadastros**, `company.manage` em **Configurações da empresa** e `proposals.share` em **Propostas comerciais**. A plataforma continua usando `TenantPolicy`. As ações de origem e o acesso ao portal mantêm suas verificações. Sem mudança de permissões, dependências ou esquema.

## Verificação local

PHP 8.5.1, MySQL de testes e Chrome com dados fictícios. A suíte ampliada passou com 143 testes e 1.949 asserções. Incluiu os testes de Clientes e os seguintes arquivos em `tests/Feature`.

- Platform · `PlatformAdministrationTest`, `DirectOwnerTest` e `FirstAccessBrowserTest`.
- Filament · `RegistrationActionsTest`, `CompanyMasksBrowserTest`, `CompanyLocationTest`, `PostalCodeTest`, `FeedbackTest`, `CompanySetupTest` e `SetupTemplatesTest`.
- Company · `CompanyReadinessTest`. Proposals · `ProposalSharingTest`. Certificates · `ArchivePortalTest`.

Depois de ampliar os cenários de `PostalCodeTest` e `CustomerNavigationTest`, os dois arquivos passaram novamente com 14 testes e 158 asserções. O navegador cobriu criação, abertura de `edit?aba=dados`, erro de CNPJ, troca de celular por fixo e salvamento. A edição manteve contatos e unidades, sem exibir registros de outro cliente. O menu foi verificado com teclado, alterações pendentes, Escape e descarte em navegação lenta.

No teste do primeiro atendimento, o serviço fictício passou a indicar compatibilidade com todos os tipos para cumprir o pré-requisito de abertura. A regra de operação permanece igual. Em administração, o teste de sucesso usa um CNPJ com dígitos verificadores válidos e o anterior cobre a rejeição.

Pint, `node --check`, `git diff --check` nos arquivos da mudança e `npm run build` passaram. A verificação no Chrome usa respostas locais do Laravel e simula a consulta de CEP. O aceite do piloto fica no [roteiro de homologação](../../planejamento/homologacao.md).
