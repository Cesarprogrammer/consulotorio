<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\Service;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Services\Availability;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AppointmentController extends Controller
{
    /** Se pidió asignar médico automáticamente y nadie está libre en ese horario. */
    private bool $noFreeDoctor = false;

    private const WITH = ['patient:id,first_name,last_name,phone,birth_date', 'service:id,name,color', 'consultation:id,appointment_id', 'doctor:id,name,color'];

    /** Citas en un rango (agenda). GET /appointments?from=2026-11-23&to=2026-11-29[&doctor_id=2] */
    public function index(Request $request)
    {
        $data = $request->validate(['from' => 'required|date', 'to' => 'required|date|after_or_equal:from', 'patient_id' => 'nullable|integer', 'doctor_id' => 'nullable|integer']);
        return Appointment::with(self::WITH)
            ->withSum('payments', 'amount')
            ->where('starts_at', '>=', Carbon::parse($data['from'])->startOfDay())
            ->where('starts_at', '<=', Carbon::parse($data['to'])->endOfDay())
            ->when($request->filled('patient_id'), fn ($q) => $q->where('patient_id', $request->patient_id))
            ->when($request->filled('doctor_id'), fn ($q) => $q->where('user_id', $request->doctor_id))
            ->orderBy('starts_at')->get();
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $this->checkSlot($request, $data);
        $appointment = Appointment::create($data + ['created_by' => $request->user()->id]);
        $this->closeWaitlist($request, $appointment);
        return response()->json($this->load($appointment), 201);
    }

    /**
     * Mover una cita arrastrándola en la agenda (o adelantarla desde la lista de espera).
     * Conserva duración y médico salvo que se indiquen. PATCH /appointments/{id}/move
     */
    public function move(Request $request, Appointment $appointment)
    {
        $in = $request->validate([
            'starts_at' => 'required|date_format:Y-m-d H:i',
            'duration_minutes' => 'nullable|integer|between:5,480',
            'user_id' => ['nullable', Rule::exists('users', 'id')->where('role', 'medico')],
            'waitlist_id' => 'nullable|integer',
        ]);
        if (! in_array($appointment->status, Appointment::MOVABLE)) {
            return response()->json(['message' => 'Solo se pueden mover citas programadas o confirmadas.'], 422);
        }
        $start = Carbon::createFromFormat('Y-m-d H:i', $in['starts_at']);
        $minutes = (int) ($in['duration_minutes'] ?? $appointment->starts_at->diffInMinutes($appointment->ends_at));
        $data = [
            'starts_at' => $start->toDateTimeString(),
            'ends_at' => $start->copy()->addMinutes($minutes)->toDateTimeString(),
            'user_id' => $in['user_id'] ?? $appointment->user_id,
            'status' => $appointment->status,
        ];
        $this->checkSlot($request, $data, $appointment->id);

        $previous = ['starts_at' => $appointment->starts_at->format('Y-m-d H:i'), 'duration_minutes' => $appointment->starts_at->diffInMinutes($appointment->ends_at), 'user_id' => $appointment->user_id];
        $appointment->update($data);
        $this->closeWaitlist($request, $appointment);
        return $this->load($appointment)->toArray() + ['previous' => $previous];
    }

    /** Si la cita se agendó desde la lista de espera, el registro queda como "agendada". */
    private function closeWaitlist(Request $request, Appointment $appointment): void
    {
        if ($request->filled('waitlist_id')) {
            WaitlistEntry::where('id', $request->integer('waitlist_id'))->where('patient_id', $appointment->patient_id)
                ->update(['status' => 'agendada', 'appointment_id' => $appointment->id]);
        }
    }

    public function update(Request $request, Appointment $appointment)
    {
        $data = $this->validated($request, $appointment);
        $this->checkSlot($request, $data, $appointment->id);
        $appointment->update($data);
        return $this->load($appointment);
    }

    /** Cambia el estado (llegó, en consulta, atendida, cancelada, no asistió...). */
    public function status(Request $request, Appointment $appointment)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(Appointment::STATUSES)],
            'cancel_reason' => 'nullable|string|max:255',
        ]);
        // Recepción puede marcar "atendida" (servicios sin nota clínica), pero no iniciar consultas.
        if ($data['status'] === 'en_consulta' && ! $request->user()->isDoctor()) {
            return response()->json(['message' => 'Solo el médico puede iniciar la consulta.'], 403);
        }
        $appointment->update($data + ['cancel_reason' => $data['status'] === 'cancelada' ? ($data['cancel_reason'] ?? null) : null]);
        $out = $this->load($appointment)->toArray();
        // Al cancelar una cita futura: ¿a quién de la lista de espera le sirve el horario?
        if ($data['status'] === 'cancelada' && $appointment->starts_at->isFuture()) {
            $out['waitlist_matches'] = WaitlistEntry::candidatesFor($appointment->starts_at, $appointment->ends_at, $appointment->user_id, $appointment->patient_id)->count();
        }
        return $out;
    }

    /** Marca como vistas las reservas/cancelaciones en línea (aviso del tablero). */
    public function markOnlineSeen()
    {
        Appointment::where('source', 'en_linea')->whereNull('seen_at')->update(['seen_at' => Carbon::now()]);
        return response()->noContent();
    }

    public function destroy(Appointment $appointment)
    {
        if ($appointment->consultation()->exists() || $appointment->payments()->exists()) {
            return response()->json(['message' => 'La cita ya tiene consulta o pagos registrados. Cancélala en lugar de eliminarla.'], 422);
        }
        $appointment->delete();
        return response()->noContent();
    }

    /** Inicia (o abre) la consulta ligada a la cita. Solo médico; queda a nombre de quien atiende. */
    public function startConsultation(Request $request, Appointment $appointment)
    {
        $consultation = $appointment->consultation ?? Consultation::create([
            'patient_id' => $appointment->patient_id,
            'appointment_id' => $appointment->id,
            'user_id' => $request->user()->id,
            'date' => Carbon::now(),
            'reason' => $appointment->reason,
        ]);
        if (! in_array($appointment->status, ['atendida'])) {
            $appointment->update(['status' => 'en_consulta']);
        }
        return ['consultation_id' => $consultation->id];
    }

    private function load(Appointment $a): Appointment
    {
        return $a->load(self::WITH)->loadSum('payments', 'amount');
    }

    private function validated(Request $request, ?Appointment $current = null): array
    {
        $data = $request->validate([
            'patient_id' => 'required|exists:patients,id',
            'service_id' => 'nullable|exists:services,id',
            'user_id' => ['nullable', Rule::exists('users', 'id')->where('role', 'medico')],
            'starts_at' => 'required|date_format:Y-m-d H:i',
            'duration_minutes' => 'nullable|integer|between:5,480',
            'reason' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:2000',
            'price' => 'nullable|numeric|min:0',
            'status' => ['nullable', Rule::in(Appointment::STATUSES)],
        ], ['user_id.exists' => 'Elige un médico válido.']);
        $service = ! empty($data['service_id']) ? Service::find($data['service_id']) : null;
        $minutes = (int) ($data['duration_minutes'] ?? $service?->duration_minutes ?? 30);
        $start = Carbon::createFromFormat('Y-m-d H:i', $data['starts_at']);
        $end = $start->copy()->addMinutes($minutes);

        $data['starts_at'] = $start->toDateTimeString();
        $data['ends_at'] = $end->toDateTimeString();
        $data['price'] = $data['price'] ?? $service?->price;
        $data['status'] = $data['status'] ?? $current?->status ?? 'programada';
        $data['user_id'] = $data['user_id'] ?? $this->autoDoctor($request, $start, $minutes, $current);
        unset($data['duration_minutes']);
        return $data;
    }

    /**
     * Sin médico elegido: el primero libre en ese horario; si nadie tiene turno,
     * quien agenda (si es médico) o el primer médico activo.
     */
    private function autoDoctor(Request $request, Carbon $start, int $minutes, ?Appointment $current): ?int
    {
        $av = new Availability($start, $start, $current?->id);
        $free = $av->firstFreeDoctor($start->toDateString(), $start->format('H:i'), $minutes, Carbon::create(2000));
        if ($free) return $free;
        $this->noFreeDoctor = true;
        return $current?->user_id
            ?? ($request->user()->isDoctor() ? $request->user()->id : null)
            ?? User::where('role', 'medico')->where('is_active', true)->orderBy('id')->value('id');
    }

    /**
     * Valida que el médico esté libre, en su turno y sin bloqueo.
     * Con force=true se permite (sobrecupo o cita fuera de horario).
     */
    private function checkSlot(Request $request, array $data, ?int $ignoreId = null): void
    {
        if ($request->boolean('force') || in_array($data['status'], Appointment::FREE)) return;

        if ($this->noFreeDoctor) {
            abort(response()->json([
                'message' => 'Ningún médico tiene ese horario libre. Si continúas, se agenda como sobrecupo con '.(User::find($data['user_id'])?->name ?? 'el médico').'.',
                'needs_confirmation' => true,
            ], 409));
        }

        $start = Carbon::parse($data['starts_at']);
        $end = Carbon::parse($data['ends_at']);
        $doctor = (int) $data['user_id'];
        $doctorName = User::find($doctor)?->name ?? 'el médico';

        $conflict = Appointment::with('patient:id,first_name,last_name')->overlapping($data['starts_at'], $data['ends_at'], $ignoreId)
            ->where('user_id', $doctor)->first();
        if ($conflict) {
            abort(response()->json([
                'message' => "{$doctorName} ya tiene a {$conflict->patient->full_name} de {$conflict->starts_at->format('H:i')} a {$conflict->ends_at->format('H:i')}.",
                'needs_confirmation' => true,
            ], 409));
        }

        $av = new Availability($start, $start, $ignoreId);
        $block = $av->blockFor($doctor, $start, $end);
        if ($block || ! $av->inShift($doctor, $start, $end)) {
            abort(response()->json([
                'message' => $block ? 'Ese horario está bloqueado'.($block->reason ? " ({$block->reason})" : '').'.' : "Ese horario está fuera del turno de {$doctorName}.",
                'needs_confirmation' => true,
            ], 409));
        }
    }
}
