# SEND · Homologação da UX 2.1

[Galeria das duas etapas](comparar.html) · [Resultado final da UX 2.2](../UX-2.2/README.md) · [PRD UX 2.1](../../ux/SEND-PRD-UX-2.1/SEND-PRD-UX-2.1.md) · [Arquivos de interface e testes](arquivos.txt)

Abra `comparar.html` localmente, mantendo as pastas de imagens ao lado do arquivo. Escolha uma tela e o tamanho da janela. Clique na captura para conferir a imagem original. A seção UX 2.1 da galeria reúne 18 telas em quatro larguras, com 72 pares verificados no Chrome. A pasta `casos` reúne mais 23 capturas de interações, validações e estados específicos.

> Este relatório registra a primeira etapa. A UX 2.2 passou a revelar os grupos conforme o cadastro avança. As medidas de Nova solicitação abaixo correspondem à versão anterior à exibição progressiva.

## O que mudou

- **Painel e listas**. O contexto da empresa e a navegação ocupam menos espaço. A visão geral destaca pendências e destinos autorizados. As listas têm mais espaço para busca, filtros e ações.
- **Clientes e equipamentos**. A criação pela lista abre em painel lateral. A edição de cliente também. Os cadastros reutilizam os formulários existentes, com dados opcionais recolhidos, confirmação de descarte e retorno à lista. As URLs diretas continuam disponíveis. O equipamento mantém código próprio e edição técnica separada.
- **Comercial**. A lista e o detalhe de solicitações priorizam identificação e itens. A proposta aproxima cliente, serviço, modalidade e totais. As linhas recolhidas conservam o contexto. As ações de documentos longos continuam acessíveis durante a rolagem.
- **Operações**. A OS destaca situação, revisão e comparação. A execução diferencia planejamento e registro efetivo. O recebimento indica quantos equipamentos foram selecionados e quais dados são compartilhados. Certificados destacam revisão consultada, correções e impedimentos.
- **Configurações e portal**. Empresa, perfil, equipe, catálogos, numeração, auditoria, mensagens e integrações receberam ajustes de hierarquia. No portal, o cliente ativo, os filtros, a situação dos documentos e a seleção para download têm prioridade.

A revisão partiu de `9c427ad`. A lista de arquivos cobre o código e os testes das duas etapas. Esta pasta contém o relatório e as evidências. A inspeção do diff manteve intactos os modelos, ações de domínio, banco, permissões, rotas, integrações externas e modelos de PDF. O painel SaaS, a consulta pública por QR e as páginas de demonstração ficaram fora do escopo. Aplicam-se, entre outras, RN-TEN-002/003, RN-ACL-001/004/006, RN-ATV-006, RN-PRO-002/005, RN-OS-004, RN-EXE-002 e RN-DIV-001 do [BRD](../../produto/BRD_2.md).

## Medidas no navegador

As páginas aproveitam a largura útil aprovada. Os campos curtos e os painéis laterais têm limites próprios. A referência foi registrada antes da implementação. Em **Nova solicitação**, o título tem 24 px, os primeiros campos têm 36 px de altura e o conteúdo começa em y = 88 px. A posição, a largura e a altura dos elementos medidos se mantiveram nas quatro janelas.

| Janela em px | Nova solicitação, margem esquerda / largura útil | Salvar cliente, y antes → depois | Salvar proposta, y antes → depois | Busca de OS, largura antes → depois |
| --- | --- | --- | --- | --- |
| 1.366 × 768 | 272 / 1.062 | 921 → 712 | 1.973 → 717 | 218 → 369 |
| 1.702 × 824 | 272 / 1.398 | 921 → 768 | 1.973 → 773 | 218 → 416 |
| 820 × 1.040 | 24 / 772 | 1.009 → 984 | 2.525 → 989 | 218 → 320 |
| 390 × 844 | 16 / 358 | 1.033 → 780 | 2.673 → 785 | 239 → 326 |

A coordenada y indica a distância em pixels do topo da janela ao início do botão, sem rolagem. Em 1.702 px, o e-mail de cliente passou de 1.366 para 624 px em um painel de 672 px. Em ambos os desktops, os rótulos de serviço e modalidade da proposta passaram de y = 707 para 605, e o resumo financeiro aparece em y = 413. Nenhuma das 144 capturas apresentou rolagem horizontal da página.

## Resultados por cenário

| Cenário | Verificação e evidência |
| --- | --- |
| UX21-01 | A comparação pixel a pixel de Nova solicitação encontrou **zero pixels diferentes** nas quatro janelas na área abaixo da barra de 64 px, excluindo a lateral de 240 px quando aberta. A navegação compartilhada mudou. [Antes](antes/request-1366.png) e [depois](depois/request-1366.png). |
| UX21-02 | Comparados o [perfil amplo](casos/overview-1366.png) e o [restrito](casos/restricted-1366.png). A suíte verifica autorizações e destinos das filas. |
| UX21-03 | Criação pelo painel com busca ativa, correção e [retorno à lista](casos/cliente-salvo-1366.png). Os testes de integração cobrem criação, edição e preservação do filtro. |
| UX21-04 | [Telefone incompleto](casos/erro-telefone-1366.png) e [contato recolhido](casos/erro-contato-390.png) revelaram o erro junto ao campo, com foco e dados preservados. Conferidos cancelamento sem mudanças, fechar, Escape, continuar editando e [descarte único](casos/descarte-390.png). Endereço parcial com cidade é permitido pela validação atual. |
| UX21-05 | [Erro de cadastro individual](casos/erro-asset-1366.png) no navegador. Teste Livewire/MySQL com coincidência, confirmação e códigos individuais. Especificações continuam no detalhe. |
| UX21-06 | [Validação do recebimento](casos/erro-receipt-390.png) em celular. Teste MySQL do caso Centi com dois equipamentos existentes e um cadastrado pelo atalho. Foram conferidos três códigos e históricos individuais. A evidência comum tem cobertura de integração. |
| UX21-07 | [Proposta independente](depois/proposal-1366.png) e [originada de solicitação](casos/source-1366.png), [erro](casos/erro-proposta-1366.png) e [rolagem](casos/proposta-rolagem-1366.png). A suíte verifica vínculos, revisão, valores e permissões financeiras. |
| UX21-08 | Ao alternar [linhas recolhidas](casos/itens-recolhidos-1366.png) e [abertas](casos/itens-valores-1366.png), os locais Norte e Sul mantiveram quantidades 2 e 3. Preço unitário de R$ 100, subtotal de R$ 500, desconto de R$ 10 e total de R$ 490. |
| UX21-09 | [Alerta de divergência](casos/alerta-divergencia-1366.png) e [comparativo no celular](casos/divergencia-390.png) com item adicional. Revisões, impedimentos e autorização têm cobertura de integração. Ver limite do resumo abaixo. |
| UX21-10 | Na execução em 390 px, selecionar serviço não realizado e enviar sem [motivo obrigatório](casos/motivo-obrigatorio-390.png) exibiu a mensagem junto ao campo. |
| UX21-11 | Conferidos no Chrome os estados [devolvido](casos/returned-1366.png) e [publicado](casos/published-1366.png). A integração verifica o acesso, o histórico e a integridade dos arquivos. |
| UX21-12 | [Busca vazia](casos/busca-vazia-390.png), filtros e recuperação após erro de campo no navegador. Paginação e erros técnicos têm cobertura automatizada. |
| UX21-13 | [Seletor de empresa](casos/selecionar-empresa-390.png), contexto ativo e menu restrito no Chrome. Permissões e proteção de credenciais na suíte. |
| UX21-14 | Portal com [equipamento](casos/portal-asset-390.png), [documento](casos/portal-item-1366.png) e [seleção em lote](casos/portal-lote-390.png). A integração verifica troca entre clientes autorizados, bloqueio de acesso cruzado, revogação e downloads individuais e ZIP. |
| UX21-15 | Teclado, toque emulado, foco, Escape e navegação lenta no Chrome. Em oito telas, testados textos de 80 caracteres e áreas de 320 × 640 e 683 × 384 px, esta última aproximando zoom de 200% em 1.366 × 768. Sem transbordamento horizontal. O rodapé volta ao fluxo normal em janelas de até 500 px de altura. |

## Método e limites de homologação

Chrome em modo headless com Puppeteer e Laravel local em ambiente de testes, com dados fictícios. Os fluxos interativos usaram respostas da aplicação e requisições Livewire. Na comparação do portal, as views Blade usaram dados de apresentação controlados. Os casos de documentos e de portal preenchido usaram HTML de respostas de integração autenticadas. A verificação adicional de textos longos usou HTML renderizado. Nenhuma imagem conceitual entrou na comparação.

- **OS**. O resumo mostra o acesso ao comparativo da OS liberada. O aviso de divergência pendente aparece quando a página atual de Execuções ou Comparativo contém uma divergência aberta. O resumo não recebe o conjunto de divergências. Um alerta global exigiria ampliar as consultas, fora do escopo do item 3.1 do PRD.
- **Homologação prática pendente**. Conferir teclado virtual e toque em aparelhos físicos, leitor de tela, zoom nativo e interrupção real de rede. O lote de três equipamentos, a troca de cliente com download, o ciclo completo de emissão e parte das configurações foram verificados por integração, sem repetição manual integral em cada dispositivo.
