<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class WaitlistEntry extends Model
{
    public const PARTS = ['cualquiera', 'manana', 'tarde'];
    public const STATUSES = ['activa', 'agendada', 'descartada'];
    /** Hora a partir de la cual se considera "tarde". */
    public const AFTERNOON = '14:00';

    protected $fillable = ['patient_id', 'service_id', 'user_id', 'date_from', 'date_to', 'days', 'part', 'notes', 'status', 'offered_at', 'appointment_id', 'created_by'];

    protected $casts = [
        'date_from' => 'date:Y-m-d',
        'date_to' => 'date:Y-m-d',
        'offered_at' => 'datetime:Y-m-d H:i',
        'user_id' => 'integer',
        'service_id' => 'integer',
        'patient_id' => 'integer',
        'appointment_id' => 'integer',
    ];

    protected $appends = ['day_list'];

    public function getDayListAttribute(): array { return $this->dayList(); }

    public function patient() { return $this->belongsTo(Patient::class)->withTrashed(); }
    public function service() { return $this->belongsTo(Service::class); }
    public function doctor() { return $this->belongsTo(User::class, 'user_id'); }
    public function appointment() { return $this->belongsTo(Appointment::class); }

    /** Días de la semana como arreglo de enteros. */
    public function dayList(): array
    {
        return $this->days === null || $this->days === '' ? [] : array_map('intval', explode(',', $this->days));
    }

    /** ¿Le sirve a este paciente un horario que empieza en $start con el médico $doctorId? */
    public function fits(Carbon $start, ?int $doctorId): bool
    {
        $date = $start->toDateString();
        if ($this->date_from->toDateString() > $date) return false;
        if ($this->date_to && $this->date_to->toDateString() < $date) return false;
        if ($this->user_id && $doctorId && $this->user_id !== $doctorId) return false;
        $days = $this->dayList();
        if ($days && ! in_array($start->dayOfWeek, $days, true)) return false;
        $time = $start->format('H:i');
        if ($this->part === 'manana' && $time >= self::AFTERNOON) return false;
        if ($this->part === 'tarde' && $time < self::AFTERNOON) return false;
        return true;
    }

    /**
     * Pacientes en espera a quienes les sirve el horario, en orden de llegada.
     * Se excluye a quien liberó el horario y a quien ya tiene otra cita a esa hora.
     */
    public static function candidatesFor(Carbon $start, Carbon $end, ?int $doctorId, ?int $excludePatientId = null): Collection
    {
        $busy = Appointment::overlapping($start, $end)->pluck('patient_id')->all();

        return static::with(['patient:id,first_name,last_name,phone,email,birth_date', 'service:id,name,duration_minutes,color', 'doctor:id,name,color'])
            ->where('status', 'activa')
            ->whereDate('date_from', '<=', $start->toDateString())
            ->where(fn ($q) => $q->whereNull('date_to')->orWhereDate('date_to', '>=', $start->toDateString()))
            ->when($excludePatientId, fn ($q) => $q->where('patient_id', '!=', $excludePatientId))
            ->whereNotIn('patient_id', $busy ?: [0])
            ->orderBy('created_at')
            ->get()
            ->filter(fn (self $e) => $e->fits($start, $doctorId))
            ->values();
    }
}
