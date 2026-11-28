<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\WaitlistEntry;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** Lista de espera: pacientes que quieren un horario antes, y huecos liberados que se les pueden ofrecer. */
class WaitlistController extends Controller
{
    private const WITH = ['patient:id,first_name,last_name,phone,email,birth_date', 'service:id,name,duration_minutes,color', 'doctor:id,name,color', 'appointment:id,starts_at,user_id'];

    public function index(Request $request)
    {
        $status = $request->input('status', 'activa');
        $entries = WaitlistEntry::with(self::WITH)
            ->when($status !== 'todas', fn ($q) => $q->where('status', $status))
            ->orderBy($status === 'activa' ? 'created_at' : 'updated_at', $status === 'activa' ? 'asc' : 'desc')
            ->limit(300)->get();

        return [
            'entries' => $this->withNextAppointment($entries),
            'openings' => $status === 'activa' ? self::openings() : [],
        ];
    }

    /** Contadores para el menú y el tablero. */
    public function summary()
    {
        return [
            'active' => WaitlistEntry::where('status', 'activa')
                ->where(fn ($q) => $q->whereNull('date_to')->orWhereDate('date_to', '>=', Carbon::today()->toDateString()))->count(),
            'openings' => count(self::openings()),
        ];
    }

    public function store(Request $request)
    {
        $entry = WaitlistEntry::create($this->validated($request) + ['created_by' => $request->user()->id, 'status' => 'activa']);
        return response()->json($entry->load(self::WITH), 201);
    }

    public function update(Request $request, WaitlistEntry $entry)
    {
        $data = $request->has('patient_id') ? $this->validated($request) : [];
        $data += $request->validate(['status' => ['sometimes', Rule::in(WaitlistEntry::STATUSES)]]);
        $entry->update($data);
        return $entry->load(self::WITH);
    }

    public function destroy(WaitlistEntry $entry)
    {
        $entry->delete();
        return response()->noContent();
    }

    /** Se le envió el ofrecimiento por WhatsApp. */
    public function offered(WaitlistEntry $entry)
    {
        $entry->update(['offered_at' => Carbon::now()]);
        return $entry->load(self::WITH);
    }

    /** Candidatos para un horario libre. GET /waitlist/matches?starts_at=2026-11-24 10:30&ends_at=...&doctor_id=2 */
    public function matches(Request $request)
    {
        $data = $request->validate([
            'starts_at' => 'required|date_format:Y-m-d H:i',
            'ends_at' => 'required|date_format:Y-m-d H:i|after:starts_at',
            'doctor_id' => 'nullable|integer',
            'appointment_id' => 'nullable|integer',
        ]);
        $start = Carbon::createFromFormat('Y-m-d H:i', $data['starts_at']);
        $end = Carbon::createFromFormat('Y-m-d H:i', $data['ends_at']);
        $freed = ! empty($data['appointment_id']) ? Appointment::find($data['appointment_id']) : null;

        return [
            'taken' => ! empty($data['doctor_id']) && Appointment::overlapping($start, $end)->where('user_id', $data['doctor_id'])->exists(),
            'candidates' => $this->withNextAppointment(WaitlistEntry::candidatesFor($start, $end, $data['doctor_id'] ?? null, $freed?->patient_id)),
        ];
    }

    /** "Ya no ofrecer este hueco" (desaparece del tablero). */
    public function closeOpening(Appointment $appointment)
    {
        $appointment->update(['opening_closed_at' => Carbon::now()]);
        return response()->noContent();
    }

    /**
     * Citas futuras canceladas cuyo horario sigue libre y le sirve a alguien de la lista de espera.
     * Incluye cancelaciones hechas por el paciente desde la agenda en línea.
     */
    public static function openings(): array
    {
        $now = Carbon::now();
        $cancelled = Appointment::with(['doctor:id,name,color', 'service:id,name,color', 'patient:id,first_name,last_name'])
            ->where('status', 'cancelada')->whereNull('opening_closed_at')
            ->whereBetween('starts_at', [$now, $now->copy()->addDays(60)])
            ->orderBy('starts_at')->get();

        $seen = [];
        $out = [];
        foreach ($cancelled as $a) {
            $key = $a->user_id.'|'.$a->starts_at->format('Y-m-d H:i');
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            if (Appointment::overlapping($a->starts_at, $a->ends_at)->where('user_id', $a->user_id)->exists()) continue; // ya se ocupó
            $n = WaitlistEntry::candidatesFor($a->starts_at, $a->ends_at, $a->user_id, $a->patient_id)->count();
            if (! $n) continue;
            $out[] = [
                'appointment_id' => $a->id,
                'starts_at' => $a->starts_at->format('Y-m-d H:i'),
                'ends_at' => $a->ends_at->format('Y-m-d H:i'),
                'user_id' => $a->user_id,
                'doctor' => $a->doctor,
                'service' => $a->service,
                'cancelled_by' => $a->patient?->full_name,
                'source' => $a->source,
                'cancelled_at' => $a->updated_at?->format('Y-m-d H:i'),
                'candidates' => $n,
            ];
        }
        return $out;
    }

    /** Agrega a cada registro la próxima cita del paciente (para ofrecer "adelantarla"). */
    private function withNextAppointment(Collection $entries): Collection
    {
        $next = Appointment::whereIn('patient_id', $entries->pluck('patient_id')->unique()->all() ?: [0])
            ->where('starts_at', '>=', Carbon::now())->whereNotIn('status', Appointment::FREE)
            ->orderBy('starts_at')->get(['id', 'patient_id', 'starts_at', 'ends_at', 'user_id', 'service_id'])
            ->groupBy('patient_id')->map->first();

        return $entries->map(fn (WaitlistEntry $e) => $e->toArray() + ['next_appointment' => $next[$e->patient_id] ?? null]);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'patient_id' => 'required|exists:patients,id',
            'service_id' => 'nullable|exists:services,id',
            'user_id' => ['nullable', Rule::exists('users', 'id')->where('role', 'medico')],
            'date_from' => 'required|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
            'days' => 'nullable|array',
            'days.*' => 'integer|between:0,6',
            'part' => ['required', Rule::in(WaitlistEntry::PARTS)],
            'notes' => 'nullable|string|max:255',
        ], ['date_to.after_or_equal' => 'La fecha "hasta" debe ser igual o posterior a "desde".']);
        $data['days'] = ! empty($data['days']) ? implode(',', array_unique(array_map('intval', $data['days']))) : null;
        return $data;
    }
}
