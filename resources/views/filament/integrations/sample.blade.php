@use(App\Services\Integrations\ChaitTest)
<div class="space-y-4 text-sm">
    <pre class="rounded-lg bg-gray-50 p-4 text-xs whitespace-pre-wrap break-all dark:bg-white/5">{{ json_encode(ChaitTest::SAMPLE, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
    <p><code>event</code> identifica o teste. Cada tentativa recebe um novo <code>event_id</code>.</p>
    <p><code>whatsapp</code>, <code>name</code> e <code>email</code> representam um contato fictício, sem telefone válido.</p>
    <p>A captura da amostra não comprova o envio de WhatsApp nem a execução de um fluxo.</p>
    <h3 class="font-semibold">Envio de proposta · exemplo comercial</h3>
    <p>Selecione e copie a amostra para o mapeamento. Use <code>whatsapp</code> como telefone e <code>evento</code> para iniciar um fluxo imediato em modo Ativo. Encaminhe <code>mensagem</code> intacta. Evite sobrescrever o nome no CRM.</p>
    <textarea readonly aria-label="Amostra comercial do Chait" rows="10" class="w-full rounded-lg bg-gray-50 p-3 text-xs dark:bg-white/5" x-on:focus="$el.select()">{{ json_encode(\App\Services\Integrations\CommercialChait::SAMPLE, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</textarea>
</div>
