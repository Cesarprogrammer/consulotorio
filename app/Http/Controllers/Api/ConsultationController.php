<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Consultation;
use App\Models\Patient;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Notas clínicas y recetas. Todo el controlador es solo para el médico. */
class ConsultationController extends Controller
{
    public function show(Consultation $consultation)
    {
        $consultation->load(['items', 'doctor:id,name,specialty,professional_license,phone', 'appointment:id,starts_at,status,service_id,price', 'appointment.service:id,name']);
        $patient = $consultation->patient;

        return $consultation->toArray() + [
            'patient' => $patient,
            // Consultas anteriores para tener contexto mientras se escribe la nota
            'previous' => Consultation::where('patient_id', $patient->id)->where('id', '!=', $consultation->id)
                ->where('date', '<=', $consultation->date)->orderByDesc('date')->limit(5)
                ->get(['id', 'date', 'reason', 'diagnosis', 'treatment', 'weight', 'systolic', 'diastolic']),
        ];
    }

    /** Consulta sin cita previa (paciente que llega directo). */
    public function store(Request $request)
    {
        $data = $request->validate(['patient_id' => 'required|exists:patients,id', 'reason' => 'nullable|string|max:255']);
        $c = Consultation::create($data + ['user_id' => $request->user()->id, 'date' => Carbon::now()]);
        return response()->json(['id' => $c->id], 201);
    }

    public function update(Request $request, Consultation $consultation)
    {
        $data = $request->validate([
            'date' => 'required|date',
            'reason' => 'nullable|string|max:255',
            'current_illness' => 'nullable|string|max:8000',
            'weight' => 'nullable|numeric|between:0.5,400',
            'height' => 'nullable|numeric|between:20,250',
            'temperature' => 'nullable|numeric|between:30,45',
            'systolic' => 'nullable|integer|between:40,300',
            'diastolic' => 'nullable|integer|between:20,200',
            'heart_rate' => 'nullable|integer|between:20,250',
            'respiratory_rate' => 'nullable|integer|between:5,80',
            'oxygen_saturation' => 'nullable|integer|between:50,100',
            'glucose' => 'nullable|integer|between:20,800',
            'physical_exam' => 'nullable|string|max:8000',
            'diagnosis' => 'nullable|string|max:4000',
            'treatment' => 'nullable|string|max:8000',
            'indications' => 'nullable|string|max:4000',
            'notes' => 'nullable|string|max:8000',
            'next_visit' => 'nullable|date',
            'items' => 'array',
            'items.*.medication' => 'required|string|max:200',
            'items.*.dose' => 'nullable|string|max:100',
            'items.*.route' => 'nullable|string|max:50',
            'items.*.frequency' => 'nullable|string|max:100',
            'items.*.duration' => 'nullable|string|max:100',
            'items.*.instructions' => 'nullable|string|max:255',
            'finish' => 'boolean',
        ], ['items.*.medication.required' => 'Escribe el medicamento en cada renglón de la receta.']);

        DB::transaction(function () use ($consultation, $data, $request) {
            $consultation->update(collect($data)->except(['items', 'finish'])->all());
            if (array_key_exists('items', $data)) {
                $consultation->items()->delete();
                foreach (array_values($data['items']) as $i => $item) {
                    $consultation->items()->create($item + ['position' => $i]);
                }
            }
            if ($request->boolean('finish') && $consultation->appointment) {
                $consultation->appointment->update(['status' => 'atendida']);
            }
        });

        return $this->show($consultation->fresh());
    }

    /** Evolución de signos vitales del paciente (gráficas). */
    public function vitals(Patient $patient)
    {
        $cols = ['weight', 'height', 'systolic', 'diastolic', 'heart_rate', 'respiratory_rate', 'glucose', 'temperature', 'oxygen_saturation'];
        // Solo consultas donde se tomó al menos un signo vital
        return Consultation::with('doctor:id,name')->where('patient_id', $patient->id)
            ->where(fn ($q) => collect($cols)->each(fn ($c) => $q->orWhereNotNull($c)))
            ->orderBy('date')->get(['id', 'date', 'user_id', ...$cols]);
    }

    /** Medicamentos usados antes, para autocompletar la receta. */
    public function medications(Request $request)
    {
        return DB::table('prescription_items')
            ->when($request->filled('q'), fn ($q) => $q->where('medication', 'like', '%'.$request->q.'%'))
            ->select('medication', DB::raw('COUNT(*) AS uses'))
            ->groupBy('medication')->orderByDesc('uses')->limit(20)->pluck('medication');
    }
}
