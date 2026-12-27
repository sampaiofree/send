# Cloudflare R2 por empresa

[Operação](README.md) · [Índice](../README.md) · [Primeiro deploy](primeiro-deploy.md#cloudflare-r2) · [Arquitetura](../engenharia/Arquitetura_Laravel_MVP.md#13-pdf-qr-e-armazenamento-adr-06) · [Testes locais](../evidencias/Operacao/r2.md)

**MVP · 26/12/2026.** A plataforma administra uma conta Cloudflare. Cada empresa usa um bucket privado, onde ficam seus arquivos. O servidor recebe as credenciais pelo ambiente. O Super Admin consulta o nome do bucket e o responsável pela conta o cria na Cloudflare. A configuração padrão continua local. A validação com R2 real está pendente.

[Configuração inicial](#configuração-inicial) · [Nova empresa](#nova-empresa) · [Homologação](#homologação) · [Diagnóstico](#diagnóstico) · [Retorno ao disco local](#retorno-ao-disco-local)

## Como o SEND escolhe o destino

O [seletor de armazenamento](../../app/Services/Files/PrivateStorage.php) usa o prefixo do ambiente seguido de um hífen e do ID numérico da empresa identificado no servidor. A razão social e o endereço do painel podem mudar sem alterar esse destino.

| Ambiente | Prefixo | ID da empresa | Bucket esperado |
|---|---|---:|---|
| Produção | `send-prod` | 42 | `send-prod-42` |
| Produção | `send-prod` | 57 | `send-prod-57` |
| Homologação | `send-hml` | 42 | `send-hml-42` |

O MySQL conserva os cadastros, vínculos, autorizações, histórico e referências dos arquivos. O R2 guarda os originais e revisões, PDFs de propostas, OS e recibos, fotos, planilhas, evidências, logotipos e ZIPs temporários do portal. Cada objeto usa uma chave interna como `tenants/42/<uuid>`. O SEND verifica autorização, empresa, cliente quando aplicável, tamanho e SHA-256 antes da entrega. O QR público do certificado continua sem acesso ao PDF.

## Configuração inicial

### 1. Preparar os buckets

1. Escolha um prefixo exclusivo por instalação e ambiente. Use letras minúsculas, algarismos e hífens. Comece por letra ou algarismo e deixe espaço para o sufixo numérico. O nome completo deve ter entre 3 e 63 caracteres.
2. Em uma instalação com empresas cadastradas, levante os IDs de todas elas antes de ativar o R2. Um operador autorizado pode consultar os IDs no banco do ambiente em modo de leitura com `SELECT id, slug FROM tenants ORDER BY id;`. Em uma instalação vazia, siga [Nova empresa](#nova-empresa) após o cadastro.
3. No [painel do R2](https://developers.cloudflare.com/r2/buckets/create-buckets/), crie um bucket por empresa com a classe Standard e a jurisdição padrão. Mantenha desativados o acesso público por `r2.dev` e o domínio público. Preserve o acervo sem regras gerais de expiração.
4. Use buckets e credenciais separados para cada ambiente. Ao iniciar uma instalação do zero com IDs reutilizados, atribua um prefixo novo. Preserve a associação original para restaurar um acervo existente.

### 2. Obter as credenciais da plataforma

Na Cloudflare, abra **R2 Object Storage → Overview**. Em **Account Details**, selecione **Manage** ao lado de **API Tokens**. Crie um token de conta com **Object Read & Write** e selecione somente os buckets dessa instalação. A criação manual dispensa permissões administrativas para o SEND. Guarde os valores **Access Key ID** e **Secret Access Key** em local protegido assim que forem exibidos. A chave secreta só aparece nessa etapa. [Guia de credenciais da Cloudflare](https://developers.cloudflare.com/r2/api/tokens/).

### 3. Configurar o servidor

Use o bloco do [`.env.example`](../../.env.example). O exemplo abaixo mostra a seleção para produção. Mantenha `PRIVATE_FILESYSTEM_DISK=private` enquanto prepara o ambiente. Preencha os valores vazios antes de ativar `r2`.

```dotenv
FILESYSTEM_DISK=local
PRIVATE_FILESYSTEM_DISK=r2
R2_ACCOUNT_ID=
R2_ACCESS_KEY_ID=
R2_SECRET_ACCESS_KEY=
R2_BUCKET_PREFIX=send-prod
```

| Variável | Valor |
|---|---|
| `FILESYSTEM_DISK` | Disco geral do Laravel. Mantenha `local`. |
| `PRIVATE_FILESYSTEM_DISK` | Seleciona as novas gravações privadas de todas as empresas do ambiente. |
| `R2_ACCOUNT_ID` | ID da conta Cloudflare com 32 caracteres hexadecimais minúsculos. |
| `R2_ACCESS_KEY_ID` | Access Key ID das credenciais S3 do R2. |
| `R2_SECRET_ACCESS_KEY` | Secret Access Key do mesmo par de credenciais S3. |
| `R2_BUCKET_PREFIX` | Parte comum do nome, sem o hífen final e sem o ID da empresa. |

O SEND calcula o [endpoint da conta e a região auto](https://developers.cloudflare.com/r2/examples/aws/aws-sdk-php/). As variáveis `AWS_*` pertencem ao disco S3 existente. Mantenha os segredos fora do Git, do painel, dos chamados e das imagens de evidência.

Aplique os mesmos valores na aplicação web, nas filas e no agendador. Se o deploy usa cache de configuração, regenere-o com `php artisan config:cache`. Reinicie os workers pelo procedimento do ambiente. Execute o [roteiro de homologação](#homologação) antes do uso real.

## Nova empresa

Com o R2 ativo, repita estes passos a cada cadastro.

- [ ] Cadastre a empresa e o proprietário em **Super Admin → Empresas → Nova empresa**. Guarde a senha temporária para entrega segura ao titular.
- [ ] Após salvar, consulte **Bucket R2 previsto** abaixo do nome da empresa. Esse texto é calculado pelo SEND e aparece mesmo que o bucket ainda precise ser criado.
- [ ] Na Cloudflare, crie o bucket privado com o nome exibido e confira o acesso da credencial da instalação. Inclua o novo bucket no escopo autorizado. Preserve o acesso aos anteriores.
- [ ] Se for preciso emitir outro par de chaves, siga a [troca de credenciais](#troca-de-credenciais). Com as mesmas chaves e o mesmo prefixo, o cadastro dispensa alterações no `.env`.
- [ ] Confirme o destino e o acesso privado antes de entregar o primeiro acesso. Acompanhe o primeiro envio e a leitura de um arquivo autorizado da empresa.

O cadastro é independente da disponibilidade do bucket. Enquanto o destino estiver ausente ou sem permissão, a empresa pode existir no painel e falhar ao gravar arquivos.

- [ ] Em empresas novas, conferir **Visão geral → Armazenamento privado**. O agendador executa `php artisan company:check-storage` a cada dez minutos. O processo web e o agendador devem compartilhar o cache. Cada teste grava, lê e remove somente o objeto temporário de chave aleatória da empresa. O resultado remoto expira em 30 minutos. Uma falha detectada substitui o sucesso anterior. Use **Verificar novamente** após corrigir o acesso.

## Homologação

Execute em ambiente autorizado, com duas empresas de teste e arquivos fictícios. Registre data, versão, responsável e resultado de cada verificação. Os [testes automatizados](../evidencias/Operacao/r2.md) usam transporte simulado.

| Verificação | Resultado esperado |
|---|---|
| Enviar e ler um arquivo em cada empresa | Um objeto por envio no bucket correto. Os bytes recuperados coincidem com o original. |
| Tentar abrir o arquivo de outra empresa ou de outro cliente pelo SEND | Acesso negado mesmo com o identificador conhecido. |
| Conferir o acesso público e a consulta por QR | Objeto indisponível sem autorização. O QR mostra apenas a projeção pública. |
| Gerar documento pela fila e baixar pelo portal | O worker usa o mesmo destino da aplicação. Apenas o contato autorizado recebe o PDF vigente e íntegro. |
| Preparar um ZIP e aguardar a expiração | Após 10 minutos, a entrega é recusada. Na próxima execução bem-sucedida de `portal:expire-downloads`, o ZIP é removido e os PDFs permanecem. |
| Simular falta de acesso em um bucket de teste | A operação falha sem gravar no disco local nem publicar um documento incompleto. |
| Conferir arquivos anteriores e restauração isolada | Cada referência recupera os bytes e o hash originais. Banco, arquivos locais e objetos R2 precisam de backup coordenado. |

## Diagnóstico

| Sintoma | O que verificar |
|---|---|
| O nome do bucket não aparece | Confira a seleção `r2` na aplicação web e o cache de configuração. |
| Uma empresa falha e as demais funcionam | Compare o nome previsto com o bucket criado e confira o escopo do token. |
| Todas as empresas falham | Confira ID da conta, par de credenciais S3, validade do token e acesso HTTPS ao endpoint. |
| O painel funciona e a emissão em fila falha | Compare a configuração dos workers com a aplicação web e confira o reinício após o deploy. |
| Arquivos antigos ficaram indisponíveis | Confira o disco registrado, os volumes locais, a conta e o prefixo originais. Preserve os documentos publicados e investigue a integridade. |
| ZIPs vencidos continuam armazenados | Confira o [agendador](../../routes/console.php) e a permissão de remoção de objetos. |

### Troca de credenciais

Crie um segundo token com acesso aos buckets necessários. Atualize o par de chaves em todos os serviços, reaplique a configuração e valide leitura de arquivo anterior e nova gravação. Depois da confirmação, revogue o token substituído. [Orientações da Cloudflare](https://developers.cloudflare.com/r2/api/tokens/).

## Retorno ao disco local

Para voltar a gravar localmente, selecione `PRIVATE_FILESYSTEM_DISK=private` e reaplique a configuração. Confirme que o volume privado está disponível aos processos que o utilizam. Preserve as credenciais, a conta, o prefixo e os buckets R2. A leitura e a limpeza de ZIPs usam o disco registrado em cada item. A troca do padrão não migra o acervo nem recupera objetos indisponíveis.

## Acompanhamento de consumo

O responsável pode abrir o bucket da empresa e consultar **Metrics** para acompanhar espaço ocupado, quantidade de objetos e operações. A [Cloudflare disponibiliza métricas por bucket](https://developers.cloudflare.com/r2/platform/metrics-analytics/). A plataforma centraliza a conta. O MVP deixa para uma etapa futura a criação automática de buckets, o painel de consumo no SEND, as franquias e a cobrança por empresa.
