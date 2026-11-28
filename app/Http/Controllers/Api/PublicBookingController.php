<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Services\Availability;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Reserva en línea (sin sesión). Nunca expone datos de otros pacientes: solo horarios libres.
 * Las citas se confirman automáticamente, llegan marcadas como "en línea" y quedan con un médico asignado
 * (el que eligió el paciente o el primero disponible).
 */
class PublicBookingController extends Controller
{
    /** Datos del consultorio, médicos, servicios reservables y reglas. */
    public function info()
    {
        $s = Setting::current();
        $av = new Availability(Carbon::today(), Carbon::today());
        $withShift = $av->doctorsOn();
        $doctors = User::whereIn('id', $withShift)->orderBy('id')->get(['id', 'name', 'specialty', 'color']);

        return [
            'enabled' => $s->online_enabled,
            'clinic' => ['name' => $s->clinic_name, 'address' => $s->address, 'phone' => $s->phone, 'email' => $s->email],
            'doctor' => $doctors->count() === 1 ? $doctors->first() : null,
            'doctors' => $doctors,
            'message' => $s->online_message,
            'rules' => ['min_hours' => $s->online_min_hours, 'max_days' => $s->online_max_days, 'cancel_hours' => $s->online_cancel_hours],
            'services' => $s->online_enabled ? $this->services()->get(['id', 'name', 'description', 'price', 'duration_minutes', 'color']) : [],
            'open_days' => \App\Models\Schedule::whereIn('user_id', $withShift)->distinct()->pluck('day_of_week')->map(fn ($d) => (int) $d)->values(),
        ];
    }

    /**
     * Días con horarios libres (para el calendario) y, si se pide una fecha, sus horarios.
     * GET /public/availability?service_id=1[&doctor_id=2][&date=2026-11-25][&token=...]
     * Sin doctor_id se combinan todos los médicos. Con token (reprogramar) se usa el médico de esa cita.
     */
    public function availability(Request $request)
    {
        $s = $this->settingsOrFail();
        $data = $request->validate([
            'service_id' => 'required|integer',
            'doctor_id' => 'nullable|integer',
            'date' => 'nullable|date_format:Y-m-d',
            'token' => 'nullable|string|max:64',
        ]);
        $service = $this->services()->findOrFail($data['service_id']);
        $own = ! empty($data['token']) ? Appointment::where('public_token', $data['token'])->first(['id', 'user_id']) : null;
        $doctor = $own?->user_id ?? ($data['doctor_id'] ?? null);

        $notBefore = Carbon::now()->addHours($s->online_min_hours);
        $first = Carbon::today();
        $last = Carbon::today()->addDays($s->online_max_days);
        $av = new Availability($first, $last, $own?->id);
        $free = fn (string $d) => collect($av->slots($d, $service->duration_minutes, $notBefore, $doctor ? (int) $doctor : null))->where('available', true)->values();

        if (! empty($data['date'])) {
            $d = Carbon::parse($data['date']);
            if ($d->lt($first) || $d->gt($last)) return ['date' => $data['date'], 'times' => []];
            return ['date' => $data['date'], 'times' => $free($data['date'])->pluck('time')];
        }

        $days = [];
        for ($d = $first->copy(); $d->lte($last); $d->addDay()) {
            $date = $d->toDateString();
            $days[] = ['date' => $date, 'free' => $free($date)->count()];
        }
        return ['days' => $days];
    }

    /** Crear la reserva. */
    public function store(Request $request)
    {
        $s = $this->settingsOrFail();
        $data = $request->validate([
            'service_id' => 'required|integer',
            'doctor_id' => 'nullable|integer',
            'date' => 'required|date_format:Y-m-d',
            'time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:150',
            'phone' => ['required', 'string', 'max:30', 'regex:/^[\d\s()+\-]{10,}$/'],
            'email' => 'nullable|email|max:150',
            'birth_date' => 'nullable|date|before_or_equal:today',
            'reason' => 'nullable|string|max:255',
            'privacy' => 'accepted',
            'website' => 'nullable|max:0', // campo trampa: las personas no lo ven, los bots lo llenan
        ], [
            'phone.regex' => 'Escribe un teléfono de 10 dígitos.',
            'privacy.accepted' => 'Debes aceptar el aviso de privacidad.',
            'website.max' => 'No se pudo procesar la solicitud.',
        ]);
        $service = $this->services()->findOrFail($data['service_id']);
        $phone = $this->normalizePhone($data['phone']);
        [$start, $end] = $this->checkRules($s, $service, $data['date'], $data['time']);

        $appointment = DB::transaction(function () use ($data, $service, $phone, $start, $end, $s) {
            $doctor = $this->pickDoctor($service, $start, $data['doctor_id'] ?? null);
            // Bloqueo del rango del médico: si dos personas piden el mismo horario a la vez, solo una lo obtiene.
            if (! $doctor || Appointment::overlapping($start, $end)->where('user_id', $doctor)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['time' => 'Ese horario ya no está disponible. Elige otro, por favor.']);
            }

            $patient = $this->findOrCreatePatient($data, $phone);
            $future = Appointment::where('patient_id', $patient->id)->where('source', 'en_linea')
                ->where('starts_at', '>=', Carbon::now())->whereNotIn('status', Appointment::FREE)->count();
            if ($future >= $s->online_max_per_phone) {
                throw ValidationException::withMessages(['phone' => "Ya tienes {$future} cita(s) próximas. Para agendar más, llama al consultorio."]);
            }

            return Appointment::create([
                'patient_id' => $patient->id,
                'service_id' => $service->id,
                'user_id' => $doctor,
                'starts_at' => $start->toDateTimeString(),
                'ends_at' => $end->toDateTimeString(),
                'status' => 'confirmada',
                'reason' => $data['reason'] ?? null,
                'price' => $service->price,
                'source' => 'en_linea',
                'public_token' => Str::random(40),
            ]);
        });

        return response()->json($this->present($appointment), 201);
    }

    public function show(string $token)
    {
        return $this->present($this->byToken($token));
    }

    public function cancel(string $token)
    {
        $a = $this->byToken($token);
        $this->ensureChangeable($a);
        $a->update(['status' => 'cancelada', 'cancel_reason' => 'Cancelada por el paciente en línea', 'seen_at' => null]);
        return $this->present($a);
    }

    /** Cambiar fecha/hora con el mismo médico. */
    public function reschedule(Request $request, string $token)
    {
        $s = $this->settingsOrFail();
        $a = $this->byToken($token);
        $this->ensureChangeable($a);
        $data = $request->validate([
            'date' => 'required|date_format:Y-m-d',
            'time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
        ]);
        $service = $a->service ?? $this->services()->firstOrFail();
        [$start, $end] = $this->checkRules($s, $service, $data['date'], $data['time']);

        DB::transaction(function () use ($a, $service, $start, $end) {
            $taken = Appointment::overlapping($start, $end, $a->id)->where('user_id', $a->user_id)->lockForUpdate()->exists();
            if ($taken || ! $this->doctorFree($service, $start, (int) $a->user_id, $a->id)) {
                throw ValidationException::withMessages(['time' => 'Ese horario ya no está disponible. Elige otro, por favor.']);
            }
            $a->update(['starts_at' => $start->toDateTimeString(), 'ends_at' => $end->toDateTimeString(), 'status' => 'confirmada', 'seen_at' => null]);
        });

        return $this->present($a->fresh());
    }

    // ------------------------------------------------------------------

    private function services()
    {
        return Service::where('is_active', true)->where('online', true)->orderBy('id');
    }

    private function settingsOrFail(): Setting
    {
        $s = Setting::current();
        abort_unless($s->online_enabled, 403, 'La agenda en línea no está disponible por ahora. Llama al consultorio para agendar.');
        return $s;
    }

    private function byToken(string $token): Appointment
    {
        abort_if(strlen($token) < 20, 404);
        return Appointment::with(['service:id,name,duration_minutes,price', 'doctor:id,name,specialty'])->where('public_token', $token)->firstOrFail();
    }

    /** Fecha y hora dentro de las reglas (anticipación mínima y máxima). */
    private function checkRules(Setting $s, Service $service, string $date, string $time): array
    {
        $start = Carbon::createFromFormat('Y-m-d H:i', "$date $time");
        $end = $start->copy()->addMinutes($service->duration_minutes);
        if ($start->lt(Carbon::now()->addHours($s->online_min_hours))) {
            throw ValidationException::withMessages(['time' => "Las citas en línea se agendan con al menos {$s->online_min_hours} hora(s) de anticipación."]);
        }
        if ($start->gt(Carbon::today()->addDays($s->online_max_days)->endOfDay())) {
            throw ValidationException::withMessages(['date' => "Solo se puede agendar hasta {$s->online_max_days} días adelante."]);
        }
        return [$start, $end];
    }

    /** Médico elegido (si está libre en ese horario) o el primero libre. */
    private function pickDoctor(Service $service, Carbon $start, ?int $requested): ?int
    {
        if ($requested) {
            return $this->doctorFree($service, $start, $requested) ? $requested : null;
        }
        $av = new Availability($start, $start);
        return $av->firstFreeDoctor($start->toDateString(), $start->format('H:i'), $service->duration_minutes);
    }

    /** El horario es uno de los que se ofrecen para ese médico (en turno, sin bloqueo, libre, alineado). */
    private function doctorFree(Service $service, Carbon $start, int $doctorId, ?int $ignoreId = null): bool
    {
        $av = new Availability($start, $start, $ignoreId);
        return collect($av->doctorSlots($start->toDateString(), $service->duration_minutes, $doctorId, Carbon::now()))
            ->contains(fn ($slot) => $slot['time'] === $start->format('H:i') && $slot['available']);
    }

    private function ensureChangeable(Appointment $a): void
    {
        $hours = Setting::current()->online_cancel_hours;
        if (in_array($a->status, ['cancelada', 'no_asistio', 'atendida', 'en_consulta', 'en_espera'])) {
            throw ValidationException::withMessages(['status' => 'Esta cita ya no se puede modificar.']);
        }
        if ($a->starts_at->lt(Carbon::now()->addHours($hours))) {
            throw ValidationException::withMessages(['status' => "Los cambios en línea se permiten hasta {$hours} hora(s) antes. Llama al consultorio."]);
        }
    }

    private function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone);
        return strlen($digits) > 10 ? substr($digits, -10) : $digits; // quita lada de país (52)
    }

    /**
     * Mismo teléfono y mismo nombre → mismo paciente. Si el teléfono existe pero el nombre es otro
     * (ej. mamá agenda para su hijo) se crea un paciente nuevo para no mezclar expedientes.
     */
    private function findOrCreatePatient(array $data, string $phone): Patient
    {
        $first = $this->plain(strtok(trim($data['first_name']), ' '));
        $candidates = Patient::whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '(', ''), ')', '') LIKE ?", ['%'.$phone])->get();
        $match = $candidates->first(fn ($p) => $this->plain(strtok($p->first_name, ' ')) === $first
            && Str::startsWith($this->plain($p->last_name), $this->plain(strtok(trim($data['last_name']), ' '))));
        if ($match) {
            if (! $match->email && ! empty($data['email'])) $match->update(['email' => $data['email']]);
            return $match;
        }
        return Patient::create([
            'first_name' => trim($data['first_name']),
            'last_name' => trim($data['last_name']),
            'phone' => $phone,
            'email' => $data['email'] ?? null,
            'birth_date' => $data['birth_date'] ?? null,
        ]);
    }

    private function plain(?string $s): string
    {
        return Str::lower(Str::ascii((string) $s));
    }

    /** Lo que ve el paciente de su propia cita (sin datos clínicos). */
    private function present(Appointment $a): array
    {
        $s = Setting::current();
        $a->loadMissing(['service:id,name,duration_minutes,price', 'doctor:id,name,specialty']);
        return [
            'token' => $a->public_token,
            'status' => $a->status,
            'starts_at' => $a->starts_at->format('Y-m-d H:i'),
            'ends_at' => $a->ends_at->format('Y-m-d H:i'),
            'service' => $a->service ? ['id' => $a->service->id, 'name' => $a->service->name, 'price' => $a->service->price, 'duration_minutes' => $a->service->duration_minutes] : null,
            'doctor' => $a->doctor ? ['name' => $a->doctor->name, 'specialty' => $a->doctor->specialty] : null,
            'patient_name' => $a->patient?->first_name,
            'reason' => $a->reason,
            'can_change' => ! in_array($a->status, ['cancelada', 'no_asistio', 'atendida', 'en_consulta', 'en_espera'])
                && $a->starts_at->gte(Carbon::now()->addHours($s->online_cancel_hours)),
            'clinic' => ['name' => $s->clinic_name, 'address' => $s->address, 'phone' => $s->phone],
            'cancel_hours' => $s->online_cancel_hours,
        ];
    }
}
