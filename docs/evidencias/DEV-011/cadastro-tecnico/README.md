# Especificações opcionais ao cadastrar equipamento

27/12/2026 · RF-03, RN-ATV-002/004/005/008, CA-13 · Verificação local com dados fictícios. Homologação com a SEND pendente.

## Roteiro

1. Na solicitação salva, abrir **Adicionar serviço → Equipamento do cliente → Cadastrar equipamento do cliente**. Selecionar um tipo com campos configurados. A seção **Especificações técnicas** aparece entre identificação e localização, inclusive para um tipo criado pelo próprio painel. Um tipo sem campos dispensa a seção.
2. Em um transmissor de pressão, informar **75,5 bar** em Limite superior. Deixar Conexão em branco mesmo que ela seja obrigatória na conferência. Trocar o tipo e voltar ao anterior. Conferir que a TAG e as especificações continuam preenchidas. Confirmar o descarte em uma segunda troca e conferir que apenas as especificações foram limpas.
3. Testar um valor fora dos limites e corrigir. Usar **Cadastrar e adicionar ao atendimento**. Verificar o equipamento na ficha do cliente e a identificação no atendimento. A operação não registra recebimento. A solicitação recebe os dados compatíveis como sugestões.
4. Alterar o limite no pedido para **50,2 bar** e salvar o item. O equipamento continua com **75,5 bar**. Repetir com os campos vazios e conferir a possibilidade de complementação pela ação **Editar especificações**.

| Tela | Desktop | Tablet | Celular |
| --- | --- | --- | --- |
| Cadastro de equipamento | [1366 px](equipamento-1366.png) | [820 px](equipamento-820.png) | [390 px](equipamento-390.png) |
| Sugestão na solicitação | [1366 px](sugestao-1366.png) | [820 px](sugestao-820.png) | [390 px](sugestao-390.png) |

[Confirmação de troca de tipo](troca-1366.png) em desktop.

## Implementação e acesso

[AssetResource](../../../../app/Filament/Resources/AssetResource.php) e [RegistrationSpecifications](../../../../app/Filament/Resources/AssetResource/RegistrationSpecifications.php) montam os campos da versão selecionada. [RegisterFormOption](../../../../app/Actions/Registrations/RegisterFormOption.php) encaminha as respostas à ação [SaveAsset](../../../../app/Actions/Assets/SaveAsset.php). A gravação com valores exige a versão exibida e rejeita versões divergentes. A entrada decimal aceita ponto e vírgula como separadores alternativos. O formato armazenado usa ponto e preserva as casas decimais. A conferência das cópias documentais mantém a validação estrita.

Continuam necessárias a permissão **Gerenciar equipamentos** (`assets.manage`, em **Cadastros**) e a autorização da operação de origem. Criar tipos exige **Gerenciar tipos de equipamento** (`asset_types.manage`). As edições posteriores da identificação e das especificações continuam separadas. O atalho do acervo permanece com dados básicos. Sem alterações nas permissões ou no banco.

## Verificação local

- PHP 8.5.1, MySQL de testes e Chrome com Laravel e Livewire. A bateria de 42 testes passou com 880 asserções em AssetTest, RequestEquipmentTest e cenários de solicitação, proposta, importação e conferência. Inclui zero, Não, vírgula decimal, troca de tipo, isolamento, acesso negado, mudança concorrente, dados parciais e histórico.
- Mais 1 teste com 75 asserções PHP e verificações em [service-cases.cjs](../../../../tests/Browser/service-cases.cjs) nas três larguras. Reproduzir com Chrome configurado e `CASE_ASSET_FIELDS_SCREENSHOTS=1 CASE_CAPTURE_DIR=/private/tmp/send-initial-review vendor/bin/phpunit tests/Feature/Proposals/CommercialIntegrationTest.php --filter test_case_equipment_registration_suggests`.
- Composer, requisitos da plataforma, Pint nos nove arquivos PHP, sintaxe JavaScript, build e verificação do diff passaram.
