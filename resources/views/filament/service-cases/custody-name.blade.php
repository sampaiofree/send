<span class="send-custody-name">
    @if(filled($equipment->name))
        <span>{{ $equipment->name }}</span>
    @endif
    <span class="send-custody-code">{{ $equipment->internal_code }}</span>
</span>
