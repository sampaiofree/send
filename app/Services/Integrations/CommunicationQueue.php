<?php

namespace App\Services\Integrations;

use App\Enums\PermissionKey;
use App\Models\CommunicationDelivery;
use Illuminate\Queue\Events\JobPopping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Throwable;

final class CommunicationQueue
{
    public const NAME = 'communications';

    // Only the listener signal is shared. No job, tenant or delivery data enters the cache.
    private static function signalKey(): string
    {
        return 'communications:listener:'.config('queue.default');
    }

    public static function recordPoll(JobPopping $event): void
    {
        if ($event->connectionName !== config('queue.default') || ! in_array(self::NAME, explode(',', $event->queue ?? ''), true)) {
            return;
        }

        try {
            Cache::put(self::signalKey(), true, 60);
        } catch (Throwable) {
            Log::warning('communications.listener_signal_unavailable');
        }
    }

    public static function summary(): array
    {
        Gate::authorize(PermissionKey::CompanyManage->value);

        $rows = CommunicationDelivery::query()->whereIn('status', ['pending', 'processing'])
            ->selectRaw('status, COUNT(*) AS total, MIN(updated_at) AS oldest')
            ->groupBy('status')->toBase()->get()->keyBy('status');
        $pending = (int) ($rows['pending']->total ?? 0);
        $processing = (int) ($rows['processing']->total ?? 0);
        $delayed = $rows->isNotEmpty() && $rows->min('oldest') < now()->subMinutes(2)->toDateTimeString();

        try {
            [$label, $color, $hint] = match (true) {
                Queue::isPaused(config('queue.default'), self::NAME) => ['Pausada', 'warning', 'O processamento está pausado. Solicite a retomada à equipe técnica.'],
                ! Cache::has(self::signalKey()) => ['Sem sinal recente', 'warning', 'Nenhum sinal do processador no último minuto. Peça à equipe técnica que confira a fila de envios.'],
                $delayed => ['Com atraso', 'warning', 'Houve atividade no último minuto. Confira os atrasos com a equipe técnica.'],
                default => ['Atividade recente', 'success', 'O processador consultou a fila no último minuto.'],
            };
        } catch (Throwable) {
            Log::warning('communications.listener_status_unavailable');
            [$label, $color, $hint] = ['Estado indisponível', 'warning', 'Não foi possível consultar o processador. Tente novamente em instantes.'];
        }

        return compact('pending', 'processing', 'delayed', 'label', 'color', 'hint');
    }
}
