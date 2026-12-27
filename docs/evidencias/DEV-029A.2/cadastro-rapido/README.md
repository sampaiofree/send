# Campos técnicos no cadastro rápido de tipo de equipamento

**Atualização posterior na mesma data.** O [agrupamento dos campos técnicos](../campos-agrupados/README.md) substituiu a escolha de visibilidade. As capturas e os resultados abaixo registram a etapa anterior.

Verificação local de 27/12/2026 com dados fictícios. RF-03, RN-ATV-002/004/005, CA-13 e UX22-06. Homologação da SEND pendente.

## Conferência no Atendimento

1. Em **Equipamentos e serviços**, abrir **Adicionar serviço** e escolher **Por tipo**. Escrever a descrição do pedido e abrir **Cadastrar tipo de equipamento**.
2. Digitar o nome. A descrição e a seção **Campos técnicos** são opcionais. É possível salvar o tipo sem nenhum campo.
3. Em **Adicionar campo**, configurar “Limite superior” como número decimal, em bar, de 0 a 100. Marcar **Exibir na solicitação**. A opção de obrigatoriedade vale para conferência e aprovação.
4. Informar um máximo negativo e tentar salvar. Conferir o erro de intervalo, corrigir o máximo e usar **Salvar e selecionar**. Verificar a seleção, a descrição do pedido e o novo campo junto a Fabricante e Modelo em **Dados do equipamento**.
5. Conferir o tipo no catálogo. A primeira versão já contém os campos configurados. Descartar o item preserva o cadastro feito para a empresa. A prévia e as alterações posteriores ficam na tela completa de tipos.

| Etapa no Chrome | Desktop | Tablet | Celular |
| --- | --- | --- | --- |
| Identificação e opção de adicionar campo | [1366 px](cadastro-1366.png) | [820 px](cadastro-820.png) | [390 px](cadastro-390.png) |
| Unidade, limites e exibição | [1366 px](campo-1366.png) | [820 px](campo-820.png) | [390 px](campo-390.png) |
| Retorno à solicitação | [1366 px](retorno-1366.png) | [820 px](retorno-820.png) | [390 px](retorno-390.png) |

## Acesso e integridade

O cadastro requer **Gerenciar tipos de equipamento** (`asset_types.manage`, em **Cadastros**) e autorização no formulário de origem. O servidor mantém as verificações de cliente, empresa, perfil e compatibilidade do serviço. O acesso a Serviços e Equipamentos permanece em **Cadastros** e as permissões de edição dos documentos permanecem em **Solicitações**, **Propostas comerciais** e **Ordens de serviço**. Sem migração ou nova permissão.

O painel usa [AssetTypeResource](../../../../app/Filament/Resources/AssetTypeResource.php) e [RegistrationActions](../../../../app/Filament/Support/RegistrationActions.php). [RegisterFormOption](../../../../app/Actions/Registrations/RegisterFormOption.php) encaminha as definições a SaveAssetType. O servidor valida a lista com [SpecificationValidator](../../../../app/Services/AssetTypes/SpecificationValidator.php) e atribui as chaves da primeira versão. Um tipo reutilizado mantém sua configuração anterior.

## Verificações executadas

PHP 8.5.1, MySQL de testes e Chrome local. Os testes de navegador usam Laravel e Livewire no ambiente de testes, sem gravar no atendimento da empresa.

- 18 testes e 217 asserções em AssetTypeTest e cenários de CustomerRequestTest, CommercialIntegrationTest, AssetTest e WorkOrderTest. Cobrem os cinco pontos de entrada, tipo sem campos, campos de seleção, limites e opções inválidos, rejeição de chaves externas, preservação do item e gravação dos valores.
- 1 teste e 72 asserções PHP com verificações adicionais em [service-cases.cjs](../../../../tests/Browser/service-cases.cjs). O cenário `itens-tipo` inclui teclado, Escape e continuidade da edição no desktop, correção de erro, retorno ao item e largura do painel nos três tamanhos. Para reproduzir, usar `CASE_TYPE_SCREENSHOTS=1 CASE_CAPTURE_DIR=/private/tmp/send-fields-review vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php --filter test_case_item_without_equipment_keeps_the_active_catalog_and_accepts_a_report` com Chrome configurado.
- 29 testes e 628 asserções em RegistrationActionsTest, RequestEquipmentTest, ServiceTypeBrowserTest e cenários relacionados de solicitações, equipamentos, catálogo e propostas. Incluem acesso permitido e negado, perfil restrito, isolamento, reutilização e descarte do cadastro no catálogo de serviços.
- Pint nos nove arquivos PHP, sintaxe do roteiro de navegador, `git diff --check` e `npm run build` passaram.
