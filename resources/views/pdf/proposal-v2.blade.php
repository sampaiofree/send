@php
    // Reuse the immutable layout. Only customer-facing text belongs in the printed details.
    foreach ($snapshot['items'] as $index => $item) {
        $details = [];
        if (filled($item['technical_instructions'] ?? null)) {
            $details[] = 'Instruções técnicas: '.$item['technical_instructions'];
        }
        if (filled($item['notes'])) {
            $details[] = 'Observações comerciais: '.$item['notes'];
        }
        $snapshot['items'][$index]['notes'] = implode("\n", $details);
    }
@endphp
@include('pdf.proposal-v1', ['technical' => $snapshot['terms']['model_type'] === 'technical'])
