<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Schedule;
use App\Models\ScheduleBlock;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Horarios libres por médico para un rango de días, con una sola carga de datos
 * (turnos, bloqueos y citas activas). La usan la agenda interna y la reserva en línea.
 *
 * - Cada turno (schedules) es de un médico; dos médicos pueden atender a la misma hora.
 * - Un bloqueo sin médico aplica a todo el consultorio.
 * - Con $doctorId = null se combina la disponibilidad de todos: un horario está libre si algún médico lo está.
 */
class Availability
{
    private Collection $schedules; // agrupados por médico y día
    private Collection $blocks;
    private Collection $busy;      // citas activas agrupadas por médico
    private Collection $doctors;
    private int $step;

    public function __construct(Carbon $from, Carbon $to, ?int $ignoreAppointmentId = null)
    {
        $start = $from->copy()->startOfDay();
        $end = $to->copy()->endOfDay();
        $this->step = max(5, Setting::current()->slot_minutes);
        $this->doctors = User::where('role', 'medico')->where('is_active', true)->orderBy('id')->pluck('id');
        $this->schedules = Schedule::whereIn('user_id', $this->doctors)->orderBy('start_time')->get()
            ->groupBy(fn ($s) => $s->user_id.'-'.$s->day_of_week);
        $this->blocks = ScheduleBlock::where('starts_at', '<', $end)->where('ends_at', '>', $start)->get();
        $this->busy = Appointment::overlapping($start, $end, $ignoreAppointmentId)->get(['id', 'user_id', 'starts_at', 'ends_at'])->groupBy('user_id');
    }

    /** Médicos activos que tienen turno ese día (o en general si no se da fecha). */
    public function doctorsOn(?string $date = null): Collection
    {
        return $this->doctors->filter(fn ($id) => $date === null
            ? $this->schedules->keys()->contains(fn ($k) => str_starts_with($k, "$id-"))
            : $this->ranges($date, $id)->isNotEmpty())->values();
    }

    /** Turnos de un médico ese día; sin médico, los de todos. */
    public function ranges(string $date, ?int $doctorId = null): Collection
    {
        $dow = Carbon::parse($date)->dayOfWeek;
        if ($doctorId) return $this->schedules->get("$doctorId-$dow", collect());
        return $this->doctors->flatMap(fn ($id) => $this->schedules->get("$id-$dow", collect()))->sortBy('start_time')->values();
    }

    private function blocksFor(int $doctorId): Collection
    {
        return $this->blocks->filter(fn ($b) => $b->user_id === null || (int) $b->user_id === $doctorId);
    }

    /** Intervalos de un médico con su disponibilidad. */
    public function doctorSlots(string $date, int $duration, int $doctorId, ?Carbon $notBefore = null): array
    {
        $notBefore ??= Carbon::now();
        $busy = $this->busy->get($doctorId, collect());
        $blocks = $this->blocksFor($doctorId);
        $slots = [];
        foreach ($this->ranges($date, $doctorId) as $range) {
            $t = Carbon::parse("$date {$range->start_time}");
            $end = Carbon::parse("$date {$range->end_time}");
            for (; $t->copy()->addMinutes($duration)->lte($end); $t->addMinutes($this->step)) {
                $to = $t->copy()->addMinutes($duration);
                $taken = $busy->first(fn ($a) => $a->starts_at->lt($to) && $a->ends_at->gt($t));
                $blocked = $blocks->first(fn ($b) => $b->starts_at->lt($to) && $b->ends_at->gt($t));
                $past = $t->lt($notBefore);
                $slots[$t->format('H:i')] = [
                    'time' => $t->format('H:i'),
                    'available' => ! $taken && ! $blocked && ! $past,
                    'reason' => $blocked ? ($blocked->reason ?: 'Bloqueado') : ($taken ? 'Ocupado' : ($past ? 'Ya pasó' : null)),
                ];
            }
        }
        return array_values($slots);
    }

    /**
     * Intervalos del día. Con médico: los suyos. Sin médico: la unión, indicando qué médicos están libres en cada hora.
     * Cada elemento: {time, available, reason, doctors: [ids libres]}
     */
    public function slots(string $date, int $duration, ?Carbon $notBefore = null, ?int $doctorId = null): array
    {
        $ids = $doctorId ? collect([$doctorId]) : $this->doctorsOn($date);
        $merged = [];
        foreach ($ids as $id) {
            foreach ($this->doctorSlots($date, $duration, $id, $notBefore) as $s) {
                $m = $merged[$s['time']] ??= ['time' => $s['time'], 'available' => false, 'reason' => $s['reason'], 'doctors' => []];
                if ($s['available']) {
                    $m['available'] = true;
                    $m['reason'] = null;
                    $m['doctors'][] = $id;
                }
                $merged[$s['time']] = $m;
            }
        }
        ksort($merged);
        return array_values($merged);
    }

    /** Primer médico libre a esa hora (para asignar automáticamente). */
    public function firstFreeDoctor(string $date, string $time, int $duration, ?Carbon $notBefore = null): ?int
    {
        foreach ($this->doctorsOn($date) as $id) {
            $slot = collect($this->doctorSlots($date, $duration, $id, $notBefore))->firstWhere('time', $time);
            if ($slot && $slot['available']) return $id;
        }
        return null;
    }

    /** ¿La hora cae dentro de un turno del médico? */
    public function inShift(int $doctorId, Carbon $start, Carbon $end): bool
    {
        return $this->ranges($start->toDateString(), $doctorId)
            ->contains(fn ($r) => $r->start_time <= $start->format('H:i') && $r->end_time >= $end->format('H:i'));
    }

    /** Bloqueo que aplica al médico en ese rango. */
    public function blockFor(int $doctorId, Carbon $start, Carbon $end): ?ScheduleBlock
    {
        return $this->blocksFor($doctorId)->first(fn ($b) => $b->starts_at->lt($end) && $b->ends_at->gt($start));
    }

    /**
     * Bloqueo que cierra el día completo: para un médico, si cubre todos sus turnos;
     * sin médico, si todos los médicos de ese día están bloqueados.
     */
    public function closingBlock(string $date, ?int $doctorId = null): ?ScheduleBlock
    {
        $ids = $doctorId ? collect([$doctorId]) : $this->doctorsOn($date);
        if ($ids->isEmpty()) return null;
        $found = null;
        foreach ($ids as $id) {
            $ranges = $this->ranges($date, $id);
            if ($ranges->isEmpty()) continue;
            $block = $this->blocksFor($id)->first(fn ($b) => $ranges->every(fn ($r) => $b->starts_at->lte(Carbon::parse("$date {$r->start_time}"))
                && $b->ends_at->gte(Carbon::parse("$date {$r->end_time}"))));
            if (! $block) return null; // al menos un médico atiende
            $found ??= $block;
        }
        return $found;
    }
}
