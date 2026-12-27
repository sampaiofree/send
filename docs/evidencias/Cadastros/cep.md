# Preenchimento de endereço pelo CEP

**26/12/2026 · Implementação local.** RF-01 e RF-02, CA-01, RN-TEN-003/005, RN-ACL-001/006, RN-CLI-001/002/004 e RN-INS-008. [Mapa de telas](../../ux/Mapa_Telas_Navegacao_MVP.md#11-configurações-e-administração) · [Arquitetura](../../engenharia/Arquitetura_Laravel_MVP.md) · [Homologação](../../planejamento/homologacao.md#entrada-e-cadastros)

## Decisões

1. O [campo compartilhado](../../../app/Filament/Support/PostalCodeField.php) consulta o CEP após 300 ms sem digitação, com oito dígitos e hífen opcional, quando o país está vazio ou indica Brasil. Cada endereço usa o próprio caminho no formulário. A [interface](../../../resources/views/filament/components/postal-code-lookup.blade.php) cancela buscas anteriores e descarta respostas que não correspondem ao CEP atual.
2. A sugestão preenche campos vazios e pode substituir sugestões anteriores intactas. Quem opera pode corrigir os dados. Número e complemento ficam por conta de quem cadastra. Em divergência de cidade ou UF com o endereço informado, a tela identifica o município encontrado para conferência e mantém os dados. A gravação continua explícita pelas ações existentes, sem atualizar cadastros em lote, documentos ou snapshots.
3. A [rota interna](../../../app/Http/Controllers/PostalCodeController.php) exige sessão, empresa ativa e autorização a cada consulta, inclusive ao usar o cache. Reutiliza `customers.manage` em **Cadastros** para clientes e instalações e `company.manage` em **Configurações da empresa** para a emitente. Sem permissões novas, migrations ou dependências adicionais.
4. O [serviço](../../../app/Services/Locations/PostalCodeLookup.php) consulta o ViaCEP somente com o CEP. O cache de 24 horas e o limite de 30 tentativas externas por minuto são separados por empresa. O limite foi definido pelo SEND. Resultados parciais permitem completar o endereço. Falhas ou ausência do CEP na base externa permitem continuar manualmente.

## Verificação local

Em PHP 8.5.1 e MySQL 8.4 dedicado (`send_test`), passaram duas rodadas com arquivos distintos de `vendor/bin/phpunit`.

| Escopo | Testes | Asserções |
|---|---:|---:|
| PostalCodeLookupTest, PostalCodeTest e CompanyMasksBrowserTest | 22 | 193 |
| CustomerNavigationTest, CustomerInterfaceTest, CustomerRegistryTest, FeedbackTest, RegistrationActionsTest, CompanyLocationTest, CompanyReadinessTest, BrazilianMasksTest, LocationCatalogTest e PermissionGroupsTest | 57 | 839 |

Chrome a 1440 e 390 px, com dados fictícios. A regressão inclui o descarte de alterações sob navegação lenta. Passaram também `composer validate`, `composer check-platform-reqs --lock`, `vendor/bin/pint --test` nos arquivos PHP da entrega, `node --check` nos dois roteiros e `npm run build`.

- [Teste do serviço](../../../tests/Feature/Company/PostalCodeLookupTest.php) com HTTP simulado e cache em memória. Cobre dados inválidos, resposta de outro CEP, município incompatível, redirecionamento, indisponibilidade, isolamento, expiração, limite e recuperação.
- [Teste de acesso e gravação](../../../tests/Feature/Filament/PostalCodeTest.php) com sessão ausente, proprietário em modo total e restrito, funcionário, permissão retirada e tentativa de acesso cruzado. No [painel de novo cliente](../../../tests/Browser/customer-postal-code.cjs), Chrome envia a consulta ao controlador local com ViaCEP simulado. O teste grava endereço principal e filial no mesmo formulário, incluindo troca rápida com resposta atrasada, CEP geral, CEP inexistente, país estrangeiro e correção manual.
- [Formulário da empresa](../../../tests/Browser/company-masks.cjs) com resposta simulada na rota interna e gravação real via Livewire no banco de testes. Exercita máscaras, troca entre UFs e cidades, divergência após salvar, indisponibilidade, edição, saída e reabertura.
- Verificação separada com o cliente HTTP do Laravel e o CEP público de exemplo da [documentação do ViaCEP](https://viacep.com.br/). O pedido HTTPS retornou HTTP 200 para 01001-000, Praça da Sé, São Paulo/SP. O catálogo local reconheceu o município. Nenhum cadastro de cliente foi usado nessa chamada.

[Captura de 1440 px](cep-1440.png) · [Captura de 390 px](cep-390.png)

A homologação pela SEND e a verificação da conectividade do ambiente de destino continuam pendentes.
