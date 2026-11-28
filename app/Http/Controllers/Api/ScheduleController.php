<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Schedule;
use App\Models\ScheduleBlock;
use App\Models\Setting;
use App\Models\User;
use App\Services\Availability;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ScheduleController extends Controller
{
    public function index()
    {
        return [
            'doctors' => User::where('role', 'medico')->where('is_active', true)->orderBy('id')->get(['id', 'name', 'specialty', 'color']),
            'schedules' => Schedule::orderBy('user_id')->orderBy('day_of_week')->orderBy('start_time')->get(),
            'blocks' => ScheduleBlock::where('ends_at', '>=', Carbon::today())->orderBy('starts_at')->get(),
        ];
    }

    /** Reemplaza el horario semanal completo (turnos de todos los médicos). */
    public function update(Request $request)
    {
        $doctorIds = User::where('role', 'medico')->pluck('id')->all();
        $data = $request->validate([
            'schedules' => 'present|array',
            'schedules.*.user_id' => ['required', Rule::in($doctorIds)],
            'schedules.*.day_of_week' => 'required|integer|between:0,6',
            'schedules.*.start_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'schedules.*.end_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
        ], ['schedules.*.user_id.required' => 'Cada turno debe tener un médico.']);

        $rows = collect($data['schedules']);
        foreach ($rows as $i => $r) {
            if ($r['end_time'] <= $r['start_time']) {
                throw ValidationException::withMessages(["schedules.$i.end_time" => 'La hora de salida debe ser después de la de entrada.']);
            }
        }
        // Turnos del mismo médico que se enciman el mismo día
        foreach ($rows->groupBy(fn ($r) => $r['user_id'].'-'.$r['day_of_week']) as $group) {
            $sorted = $group->sortBy('start_time')->values();
            for ($i = 1; $i < $sorted->count(); $i++) {
                if ($sorted[$i]['start_time'] < $sorted[$i - 1]['end_time']) {
                    $name = User::find($sorted[$i]['user_id'])?->name;
                    throw ValidationException::withMessages(['schedules' => "Los turnos de {$name} se enciman el mismo día."]);
                }
            }
        }

        DB::transaction(function () use ($rows) {
            Schedule::query()->delete();
            $rows->each(fn ($r) => Schedule::create($r));
        });

        return $this->index();
    }

    public function storeBlock(Request $request)
    {
        $data = $request->validate([
            'user_id' => ['nullable', Rule::exists('users', 'id')->where('role', 'medico')], // null = todo el consultorio
            'starts_at' => 'required|date',
            'ends_at' => 'required|date|after:starts_at',
            'reason' => 'nullable|string|max:150',
        ]);
        $block = ScheduleBlock::create($data);
        $affected = Appointment::overlapping($block->starts_at, $block->ends_at)
            ->when($block->user_id, fn ($q) => $q->where('user_id', $block->user_id))->count();
        return response()->json($block->toArray() + ['affected_appointments' => $affected], 201);
    }

    public function destroyBlock(ScheduleBlock $block)
    {
        $block->delete();
        return response()->noContent();
    }

    /**
     * Horarios para una fecha. Con doctor_id: los de ese médico. Sin él: la unión (cada hora indica qué médicos están libres).
     * GET /availability?date=2026-11-25&duration=30&doctor_id=2&ignore_id=12
     */
    public function availability(Request $request)
    {
        $data = $request->validate([
            'date' => 'required|date_format:Y-m-d',
            'duration' => 'nullable|integer|between:5,480',
            'doctor_id' => 'nullable|integer',
            'ignore_id' => 'nullable|integer',
        ]);
        $day = Carbon::parse($data['date']);
        $doctor = $data['doctor_id'] ?? null;
        $av = new Availability($day, $day, $data['ignore_id'] ?? null);

        if ($av->ranges($data['date'], $doctor)->isEmpty()) {
            return ['closed' => true, 'reason' => $doctor ? 'El médico no tiene turno este día.' : 'El consultorio no atiende este día.', 'slots' => []];
        }
        $closing = $av->closingBlock($data['date'], $doctor);
        return [
            'closed' => (bool) $closing,
            'reason' => $closing ? ($closing->reason ?: 'Día bloqueado') : null,
            'slots' => $av->slots($data['date'], (int) ($data['duration'] ?? Setting::current()->slot_minutes), null, $doctor),
        ];
    }
}
