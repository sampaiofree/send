<div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs">
    <p class="font-medium text-slate-700">{{ $intervention['service'] }}</p>
    <p class="mt-1 {{ match($intervention['state']) {'overdue' => 'text-red-700', 'due_today' => 'text-amber-700', 'upcoming' => 'text-emerald-700', default => 'text-slate-600'} }}">
        {{ match($intervention['state']) {'overdue' => 'Vencido', 'due_today' => 'Vence hoje', 'upcoming' => 'A vencer', 'undefined' => 'Não definido', default => 'Pendente de confirmação'} }}
        @if($intervention['next_due_date']) · {{ \Illuminate\Support\Carbon::parse($intervention['next_due_date'])->format('d/m/Y') }}@endif
    </p>
</div>
