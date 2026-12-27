# Empresa · Rodapé padrão, acreditação e responsabilidade técnica

[Módulos](../README.md) · [Modelo de dados](../../engenharia/Modelagem_Banco_Dados_MVP.md#42-tenant_settings) · [Verificação local](../../evidencias/Empresa/README.md#configurações-documentais)

## O que foi ocultado

Em 24/12/2026, a tela **Configurações → Empresa** (CFG-03, RF-01) deixou de exibir **Configurações documentais** e **Acreditação e responsabilidade técnica**. Os modelos atuais de proposta, OS, certificado e laudo não utilizam esses sete campos. O [certificado de manômetro](../../../resources/views/pdf/pressure-gauge-reference-v4.blade.php) monta o próprio rodapé com dados de identificação, endereço e contato da emitente.

O formulário de Empresa omite essas informações do estado inicial e dos dados que envia para gravação. Quem editar o nome, o contato ou o endereço mantém os valores anteriores. A ocultação vale para todas as empresas, inclusive para o proprietário com acesso total.

## Onde estão os dados

Cada empresa tem seu próprio registro em [`tenant_settings`](../../../app/Models/TenantSetting.php). A primeira parte de cada caminho é a coluna JSON e a segunda é a chave. Todos os campos são textos opcionais. Os limites vêm de [`UpdateCompanySettings`](../../../app/Actions/Company/UpdateCompanySettings.php).

| Campo | Caminho em `tenant_settings` | Limite em caracteres |
|---|---|---:|
| Rodapé padrão | `document_defaults.footer` | 3.000 |
| Organismo de acreditação | `accreditation_profile.organization` | 160 |
| Identificação do laboratório | `accreditation_profile.identifier` | 100 |
| Responsável técnico | `accreditation_profile.responsible_name` | 160 |
| Registro profissional | `accreditation_profile.responsible_registration` | 100 |
| Referências | `accreditation_profile.reference` | 500 |
| Texto aprovado de acreditação | `accreditation_profile.approved_text` | 3.000 |

**Padrões da proposta continua em uso.** A página edita `document_defaults.technical_scope` e `document_defaults.conditions` por meio de [`UpdateProposalDefaults`](../../../app/Actions/Company/UpdateProposalDefaults.php). Ambas as ações mesclam as chaves de `document_defaults` para que a gravação de um texto preserve os demais. Já `accreditation_profile` é substituído por inteiro quando enviado. Se apenas parte do perfil voltar à tela, preservar as chaves ocultas na ação antes de gravar.

## Como reativar

1. **Definir o uso.** Identificar os documentos e as versões que receberão cada campo. Para o rodapé, decidir se o texto complementa ou substitui o conteúdo atual e o que exibir quando estiver vazio. Conferir os textos já cadastrados antes de incluí-los em novos documentos.
2. **Restaurar a edição.** Em [`CompanySettings`](../../../app/Filament/Pages/CompanySettings.php), carregar em `mount()` apenas as chaves escolhidas para a empresa ativa. Em `form()`, usar `OptionalSection` e os caminhos da tabela. Usar `Textarea` para rodapé, referências e texto aprovado e `TextInput` para os demais. Manter a validação no servidor e a permissão `company.manage` na categoria **Configurações da empresa**. A estrutura atual já comporta os sete campos.
3. **Integrar ao documento.** Reexibir os campos só restabelece o cadastro. Para imprimi-los, copiar os valores aplicáveis para o snapshot da nova revisão e usar esse snapshot no modelo Blade versionado, com texto escapado. Preservar PDFs, hashes e revisões anteriores (RN-TEN-005, CA-10). O nome do responsável não concede autorização técnica. Validar escopo, marcas e declarações antes do uso oficial (RN-ACL-002, RN-CER-006, PV-03 e PV-04 do [BRD](../../produto/BRD_2.md)).
4. **Verificar a mudança.** Ajustar os testes de campos ocultos em [`FeedbackTest`](../../../tests/Feature/Filament/FeedbackTest.php). Cobrir valores vazios, limites, edição parcial, preservação dos padrões da proposta, acesso negado e isolamento entre empresas. Se houver impressão, conferir a paginação com texto longo e confirmar que editar a empresa não altera documentos emitidos.
