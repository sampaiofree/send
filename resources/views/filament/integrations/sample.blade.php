@use(App\Services\Integrations\ChaitTest)
<div class="space-y-4 text-sm">
    <p>O teste usa os mesmos campos do envio de propostas, com dados fictícios e sem telefone válido.</p>
    <textarea readonly aria-label="Exemplo de webhook do Chait" rows="8" class="w-full rounded-lg bg-gray-50 p-3 text-xs dark:bg-white/5" x-on:focus="$el.select()">{{ json_encode(ChaitTest::sample(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</textarea>
    <p>No Chait, mapeie <code>whatsapp</code> para o telefone e <code>nome</code> para o contato, preservando nomes já cadastrados. Use um fluxo sem condição para enviar <code>mensagem</code> como recebida, incluindo os links.</p>
    <p>O Chait usa <code>event_id</code> para identificar repetições. Cada teste gera um novo identificador.</p>
    <p>O teste confirma apenas a captura da amostra. Para enviar propostas, coloque o webhook em modo Ativo.</p>
</div>
