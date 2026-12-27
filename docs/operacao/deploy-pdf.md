# Geração e importação de PDFs no servidor

[Operação](README.md) · [Primeiro deploy](primeiro-deploy.md) · [Arquitetura](../engenharia/Arquitetura_Laravel_MVP.md) · [Pendências](../planejamento/pendencias.md)

**DEV-044 e DEV-045 · 26/12/2026.** Execute este roteiro na primeira instalação, em cada novo servidor e ao atualizar PHP, Node, Chrome, qpdf, fontes ou dependências dos documentos. O teste da seção 4 é manual e pode ser repetido após cada deploy. A aplicação ainda não executa essa verificação automaticamente.

O [PdfRenderer](../../app/Services/Documents/PdfRenderer.php) usa Browsershot, Node.js, Puppeteer e Chrome para gerar propostas, ordens de serviço, recibos de entrega e certificados nativos. O [PdfValidator](../../app/Services/Documents/PdfValidator.php) usa Fileinfo e FPDI para verificar o resultado. A prévia HTML pode funcionar mesmo com o gerador indisponível. Confira o **arquivo PDF**.

Em **Importar certificado existente**, o [leitor do acervo](../../app/Services/Documents/ArchivePdfReader.php) usa qpdf para inspecionar PDFs com índice ou objetos comprimidos, inclusive híbridos. A inspeção usa uma cópia expandida. Somente o original é armazenado, com o respectivo SHA-256. Não se valida a autenticidade da assinatura. A emissão interna e a anexação de PDF durante uma execução mantêm as regras anteriores.

## 1. Preparar o servidor

- [ ] Conferir PHP 8.5.x no terminal, no PHP-FPM e nos processos de fila. Verificar as [extensões da aplicação](../engenharia/Arquitetura_Laravel_MVP.md), em especial DOM, Fileinfo, GD e Mbstring, e a disponibilidade de `proc_open` para iniciar o Node. O Composer verifica apenas o PHP em que foi executado.
- [ ] Disponibilizar Node **22.x a partir de 22.12.0**, conforme [package.json](../../package.json), e npm para a instalação. Usar uma distribuição mantida e compatível com o sistema e a arquitetura da máquina. Conferir `node` no `PATH` efetivo do PHP-FPM e dos workers. O perfil de shell do operador pode ser diferente.
- [ ] Executar Chrome com sandbox e usuário sem privilégios. Permitir leitura e execução dos binários, bibliotecas e módulos, com escrita nos temporários, perfil do navegador e diretórios de trabalho do Laravel. Garantir espaço, memória e processos disponíveis para a concorrência esperada. Em contêineres, conferir também `/dev/shm`.
- [ ] Preservar o acesso a `vendor/`, `node_modules/`, `resources/views/pdf/`, `resources/pdf/`, `resources/css/` e `resources/js/`. A proposta lê CSS e o paginador em tempo de execução. O certificado usa fontes e imagens incorporadas. Publicar somente `public/` como raiz web. Manter o bloqueio de recursos externos no renderizador.

**Exemplo para Debian 12 em Linux x86-64.** Este exemplo pressupõe PHP, Composer 2, Node e npm já provisionados. Instalar as bibliotecas do sistema com o administrador da máquina. Para outra distribuição, conferir a [lista de dependências e as orientações de sandbox do Puppeteer](https://pptr.dev/troubleshooting) e adaptar os pacotes. Em outra arquitetura, verificar a disponibilidade de Chrome compatível antes de escolher a imagem.

```bash
sudo apt-get update
sudo apt-get install -y ca-certificates fontconfig fonts-liberation \
  libasound2 libatk-bridge2.0-0 libatk1.0-0 libatspi2.0-0 libcairo2 libcups2 \
  libdbus-1-3 libdrm2 libexpat1 libgbm1 libglib2.0-0 libgtk-3-0 libnspr4 \
  libnss3 libpango-1.0-0 libpangocairo-1.0-0 libx11-6 libx11-xcb1 libxcb1 \
  libxcomposite1 libxcursor1 libxdamage1 libxext6 libxfixes3 libxi6 \
  libxkbcommon0 libxrandr2 libxrender1 libxss1 libxtst6 xdg-utils
```

### Leitor do acervo

Instalar [qpdf](https://qpdf.readthedocs.io/en/stable/cli.html) na imagem de execução de **cada instância web que recebe a importação**. A leitura ocorre na requisição HTTP. A instalação só no servidor de filas ou de build é insuficiente. Manter o pacote atualizado. No Debian ou Ubuntu, com o administrador da máquina, executar

```bash
sudo apt-get update
sudo apt-get install -y --no-install-recommends qpdf
command -v qpdf
/usr/bin/qpdf --version
```

- [ ] Definir o caminho absoluto da seção 3. Confirmar que o usuário do PHP-FPM consegue executar o programa, que `proc_open` está habilitado e que Fileinfo e Zlib estão disponíveis. Verificar o ambiente do serviço, inclusive `open_basedir`, permissões e bibliotecas. Usar um executável que o usuário web não possa alterar.
- [ ] Permitir temporários privados fora de `public/` no diretório efetivo de `sys_get_temp_dir()`. O PHP fecha o arquivo de entrada após a inspeção. A saída do leitor fica em memória. Dimensionar memória e tempo para a concorrência esperada e limitar recursos dos serviços no sistema operacional.
- [ ] O upload do acervo admite **10 MiB** e até **100 páginas**. A cópia de inspeção pode ocupar até **20 MiB**. O conjunto das chamadas ao qpdf tem prazo de **10 segundos**. Ajustar limites de upload, requisição, PHP e proxy sem remover os limites da aplicação. O limite da cópia não é um limite de memória do processo externo.
- [ ] No macOS, verificar `command -v qpdf` e `qpdf --version`. Antes de usar [Homebrew](https://formulae.brew.sh/formula/qpdf), conferir `brew install --dry-run qpdf` e o impacto sobre dependências já instaladas, como OpenSSL. O teste local usou qpdf 12.4.2. Não copiar binários do Mac para Linux.

## 2. Instalar a versão do projeto e o Chrome

Na raiz da versão, com o usuário de implantação, conferir os executáveis e instalar as dependências pelos dois lockfiles, conforme a [seção 2 do primeiro deploy](primeiro-deploy.md#2-comandos-existentes). Escolher **uma** das opções abaixo antes do `npm ci`. Os comandos de npm deste guia substituem os equivalentes do roteiro principal.

```bash
command -v node
node --version
npm --version
php -v
```

### Opção A · Chrome selecionado pelo Puppeteer

Usar um diretório persistente fora da raiz pública. Ajustar `/srv/send` à instalação. O usuário de implantação precisa poder criar o diretório. Os usuários do PHP-FPM e dos workers precisam conseguir atravessar os diretórios e executar o navegador. Definir o cache antes de instalar. Para obter o caminho da versão correta, retirar eventuais variáveis de outra instalação apenas no shell de preparação.

```bash
unset PUPPETEER_EXECUTABLE_PATH PUPPETEER_SKIP_DOWNLOAD
export PUPPETEER_CACHE_DIR=/srv/send/shared/puppeteer
mkdir -p "$PUPPETEER_CACHE_DIR"
npm ci --include=dev
npm run build
./node_modules/.bin/puppeteer browsers install chrome
node --input-type=module -e "import puppeteer from 'puppeteer'; console.log(await puppeteer.executablePath())"
```

Copiar o caminho absoluto exibido para a configuração da seção 3. A instalação explícita cobre o caso em que o npm não executou o download automático. Se o servidor final não tiver acesso à internet, preparar o navegador e os módulos em uma imagem compatível e distribuir o diretório completo do Chrome, com suas bibliotecas e recursos. Preservar a versão anterior durante a janela de reversão.

### Opção B · Chrome já instalado no sistema

Verificar compatibilidade com a versão travada do Puppeteer. Apontar para o executável real do servidor. O comando abaixo usa um exemplo de caminho. Evitar o download adicional somente nesta instalação.

```bash
/usr/bin/google-chrome --version
PUPPETEER_SKIP_DOWNLOAD=true npm ci --include=dev
npm run build
```

Em ambas as opções, manter o Puppeteer como dependência de execução em `node_modules` na raiz da aplicação. Se os ativos forem compilados em outra máquina, instalar também as dependências de execução no destino com `npm ci --omit=dev`, preparando o Chrome conforme a opção escolhida. Para a opção B, aplicar `PUPPETEER_SKIP_DOWNLOAD=true` também a esse comando. Não copiar módulos ou binários do macOS para Linux. Consultar a [instalação](https://pptr.dev/guides/installation) e a [configuração do Puppeteer](https://pptr.dev/guides/configuration).

## 3. Configurar aplicação e serviços

| Configuração | Onde definir e como verificar |
|---|---|
| `PDF_QPDF_PATH` | Caminho absoluto do qpdf no ambiente Laravel. O padrão é `/usr/bin/qpdf`, com detecção de `/opt/homebrew/bin/qpdf` no macOS. Para outro local, usar o caminho obtido com `command -v qpdf`. |
| `PDF_CHROME_PATH` | No ambiente Laravel, informar o caminho absoluto do executável obtido na seção 2. [config/documents.php](../../config/documents.php) fornece o valor ao Browsershot. Evita depender do cache pessoal do operador. |
| `PUPPETEER_EXECUTABLE_PATH` | Se usar o Puppeteer diretamente, exportar o mesmo caminho no ambiente do processo Node. Uma entrada apenas no `.env` do Laravel não garante que o processo externo a receba. |
| `PUPPETEER_CACHE_DIR` | Na opção A, usar o mesmo diretório na instalação e nos processos que descobrem o Chrome pelo cache. Com caminho explícito, o renderizador aponta diretamente para o executável. |
| `APP_URL`, `PROPOSAL_PUBLIC_ORIGIN` e `DOCUMENT_VERIFICATION_URL` | Usar origens HTTPS públicas corretas. O QR usa `APP_URL` quando a variável de verificação está ausente. Se houver outro domínio, informar a base de verificação sem o token, sem parâmetros e sem `/certificate-verification`. Testar antes de numerar documentos. |
| `PRIVATE_FILESYSTEM_DISK` | Usar `private` com `storage/app/managed-private` persistente ou `s3` privado configurado. Garantir acesso aos mesmos arquivos na web e nas filas. Validar leitura, gravação, backup e restauração. Nunca criar um link público para esse diretório. |

Após definir a configuração de produção e a chave da aplicação, reconstruir o cache com `php artisan config:cache`, recarregar o PHP-FPM se necessário e renovar os workers com `php artisan queue:restart` sob um supervisor que os inicie novamente. Conferir que todos estão na mesma versão. Em instalação nova, iniciar os serviços após as migrations.

Com `QUEUE_CONNECTION=redis`, manter um processo supervisionado para cada comando abaixo. O último consome a fila padrão configurada em `REDIS_QUEUE`. Conferir também o agendador do [primeiro deploy](primeiro-deploy.md).

```bash
php artisan queue:work redis --queue=certificates
php artisan queue:work redis --queue=communications
php artisan queue:work redis
```

O renderizador tem limite de 60 segundos. A [publicação de certificado](../../app/Jobs/PublishCertificate.php) usa 75 segundos e uma tentativa. Manter `REDIS_QUEUE_RETRY_AFTER` acima do maior tempo limite de job ou worker na conexão (padrão de 90 segundos no projeto). Dar tempo para o supervisor encerrar o trabalho em curso. Conferir também os limites do proxy e do PHP-FPM nas requisições síncronas.

## 4. Validar após o deploy

Na raiz da versão, repetir como usuário de cada serviço, com o respectivo ambiente. Conferir `npm ls puppeteer --depth=0`, `node --version` e a versão do Chrome. No Linux, executar `ldd /caminho/do/binario/chrome` no binário ELF confiável e resolver qualquer indicação de `not found`. Se o comando de início for um script, localizar o binário real para o `ldd`.

O teste abaixo inicializa o Laravel, usa a configuração do Chrome, gera uma página fictícia em memória e valida os bytes. Não cria empresa, reserva número, publica documento ou envia mensagem. O resultado esperado é `PDF OK (1 página)` e código de saída zero.

```bash
php <<'PHP'
<?php
use App\Services\Documents\PdfValidator;
use Illuminate\Contracts\Console\Kernel;
use Spatie\Browsershot\Browsershot;

try {
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $shot = Browsershot::html('<meta charset="utf-8"><p>Verificação do SEND · ação 123</p>')
        ->setNodeModulePath(base_path('node_modules'))
        ->disableJavascript()->allowLocalFileAccess(false)
        ->blockUrls(['http:', 'https:', 'ftp:', 'ws:', 'wss:'])
        ->disableRedirects()->format('A4')->timeout(60);
    if ($path = config('documents.chrome_path')) {
        $shot->setChromePath($path);
    }
    if (app(PdfValidator::class)->inspect($shot->pdf())->getPageCount() !== 1) {
        throw new RuntimeException('Paginação inesperada.');
    }
} catch (Throwable $error) {
    file_put_contents('php://stderr', 'Falha no teste de PDF · '.$error::class.PHP_EOL);
    exit(1);
}
echo "PDF OK (1 página)\n";
PHP
```

### Teste do leitor do acervo

Na raiz da versão, executar como usuário da aplicação com a configuração efetiva do serviço. Usar a [amostra sintética PDF 1.7](../../tests/Fixtures/documents/archive-compressed.pdf) da mesma versão. Se o artefato de produção excluir `tests/`, disponibilizar somente a amostra fora da raiz pública e exportar `SEND_PDF_SAMPLE=/caminho/privado/archive-compressed.pdf` no shell da verificação. O comando confere o hash e executa a validação real. Não grava certificado, reserva número ou envia mensagem. Esperar `Acervo OK · PDF com índice comprimido` e saída zero.

```bash
php <<'PHP'
<?php
use App\Services\Documents\PdfValidator;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

try {
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $fixture = getenv('SEND_PDF_SAMPLE') ?: base_path('tests/Fixtures/documents/archive-compressed.pdf');
    $bytes = file_get_contents($fixture);
    if (hash('sha256', $bytes) !== '1fcd1ffed6e88e3d04cda75596ddca68e73fb14e652f76862cb701dc6e04f3db') {
        throw new RuntimeException('Amostra diferente da esperada.');
    }
    app(PdfValidator::class)->inspectArchive($bytes);
    echo "Acervo OK · PDF com índice comprimido\n";
} catch (Throwable $e) {
    $reason = $e instanceof ValidationException ? $e->getMessage() : $e::class;
    file_put_contents('php://stderr', 'Falha no teste do acervo · '.$reason.PHP_EOL);
    exit(1);
}
PHP
```

**Verificação funcional.** O teste de terminal cobre o motor. Confirmar o PHP-FPM, as filas e os modelos com dados fictícios em ambiente isolado e configuração equivalente. Em produção, usar somente operações autorizadas e documentos legítimos. Não abrir uma emissão oficial para testar infraestrutura.

- [ ] Conferir proposta com mais de uma página, OS e recibo. Abrir os PDFs privados, conferir A4, margens, cabeçalho, totais, quebras, acentos e logotipo.
- [ ] Conferir o PDF candidato do certificado, fontes e QR impresso. Verificar a publicação pela fila no ensaio autorizado, a revisão e o hash do arquivo. Confirmar acesso privado do contato correto, recusa de acesso cruzado e consulta pública mínima pelo QR. A aprovação técnica e os aceites PV-03/04 continuam obrigatórios quando aplicáveis.
- [ ] No ensaio isolado pelo PHP-FPM, importar a amostra com `certificates.import_existing`, sem ativar notificações. Baixar o arquivo privado e comparar os bytes com `cmp` ou os dois hashes com `sha256sum`. Confirmar recusa de um PDF protegido e preservação da revisão anterior. O teste de terminal isolado não comprova funcionamento no PHP-FPM.
- [ ] Registrar data, versão implantada, sistema e arquitetura, versões do Node, Puppeteer, Chrome e qpdf, resultado por processo, duração, erros e responsável pelo aceite. Omitir segredos, dados pessoais, tokens e conteúdo de documentos.

## 5. Diagnóstico e retorno

| Sintoma | Ação |
|---|---|
| `node` ou `puppeteer` ausente | Verificar `PATH` do serviço, raiz da versão, `node_modules` e instalação pelo lockfile. |
| Leitor de índice comprimido indisponível | Conferir `PDF_QPDF_PATH`, cache, permissões, `proc_open`, temporários, memória e o registro `archive_pdf.reader_unavailable`. Repetir o teste do acervo. PDFs clássicos seguem o fluxo original. |
| Índice moderno recusado | Conferir a amostra de controle. Se passar, verificar o arquivo com o emissor. Erros e avisos do qpdf impedem o aceite. Não reparar, converter ou regravar um certificado assinado. |
| Chrome não encontrado ou acesso negado | Conferir caminho após atualização, dono do cache, permissões, bibliotecas e configuração em cada máquina. Recarregar configuração e processos. |
| Falha de sandbox | Corrigir usuário, política de isolamento e suporte do sistema ou da imagem. Manter o sandbox ativo. |
| Tempo excedido, fila parada ou PDF incompleto | Inspecionar logs restritos, `php artisan queue:failed`, consumo de memória, temporários, fontes, paginação e filas. O validador aceita de 1 a 100 páginas e até 20 MiB. |

Se a verificação falhar, interromper a liberação da versão afetada. Corrigir e repetir o teste. Se necessário, voltar à versão compatível do aplicativo, navegador e configuração conforme o plano de retorno. Preservar chaves, arquivos, históricos e séries. Conferir o estado de cada operação antes de repetir um job. Nunca regenerar PDFs publicados nem reaproveitar números.
