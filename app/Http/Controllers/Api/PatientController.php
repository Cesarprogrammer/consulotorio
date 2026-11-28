<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Patient;
use Carbon\Carbon;
use Illuminate\Http\Request;

class PatientController extends Controller
{
    public function index(Request $request)
    {
        $today = Carbon::now()->toDateTimeString();
        $q = Patient::query()
            ->when($request->boolean('archived'), fn ($q) => $q->onlyTrashed())
            ->when($request->filled('search'), fn ($q) => $this->searchWords($q, $request->search, ['first_name', 'last_name', 'phone', 'email', 'curp']))
            ->addSelect(['patients.*',
                'last_visit' => \App\Models\Consultation::selectRaw('MAX(date)')->whereColumn('patient_id', 'patients.id'),
                'next_appointment' => Appointment::selectRaw('MIN(starts_at)')->whereColumn('patient_id', 'patients.id')
                    ->where('starts_at', '>=', $today)->whereNotIn('status', Appointment::FREE),
            ])
            ->orderBy('last_name')->orderBy('first_name');

        $page = $q->paginate(min((int) $request->input('per_page', 25), 100));
        $page->getCollection()->each(fn ($p) => $this->shape($request, $p));
        return $page;
    }

    /** Búsqueda rápida para autocompletar (agenda, cobros). */
    public function search(Request $request)
    {
        $term = trim((string) $request->input('q'));
        return Patient::query()
            ->when($term !== '', fn ($q) => $this->searchWords($q, $term, ['first_name', 'last_name', 'phone']))
            ->orderBy('last_name')->limit(15)
            ->get(['id', 'first_name', 'last_name', 'phone', 'birth_date']);
    }

    public function store(Request $request)
    {
        $patient = Patient::create($this->validated($request));
        return response()->json($this->shape($request, $patient), 201);
    }

    public function show(Request $request, int $id)
    {
        $patient = Patient::withTrashed()->findOrFail($id);
        $data = $this->shape($request, $patient)->toArray();

        $data['appointments'] = $patient->appointments()->with('service:id,name,color')->orderByDesc('starts_at')->limit(50)->get();
        $data['payments'] = $patient->payments()->orderByDesc('paid_at')->orderByDesc('id')->limit(50)->get();
        $data['stats'] = [
            'consultations' => $patient->consultations()->count(),
            'appointments' => $patient->appointments()->count(),
            'no_shows' => $patient->appointments()->where('status', 'no_asistio')->count(),
            'paid_total' => round((float) $patient->payments()->sum('amount'), 2),
            'last_visit' => $patient->consultations()->max('date'),
            'files' => \App\Models\PatientFile::where('patient_id', $patient->id)->count(),
        ];
        if ($request->user()->isDoctor()) {
            $data['consultations'] = $patient->consultations()->with('doctor:id,name')->withCount(['items', 'files'])
                ->orderByDesc('date')->get(['id', 'patient_id', 'user_id', 'date', 'reason', 'diagnosis', 'weight', 'height',
                    'systolic', 'diastolic', 'heart_rate', 'temperature', 'glucose', 'oxygen_saturation', 'next_visit']);
        }
        return $data;
    }

    public function update(Request $request, int $id)
    {
        $patient = Patient::withTrashed()->findOrFail($id);
        $patient->update($this->validated($request));
        return $this->shape($request, $patient);
    }

    /** Archivar (el expediente se conserva; la NOM-004 pide guardarlo al menos 5 años). */
    public function destroy(Patient $patient)
    {
        $patient->delete();
        return response()->noContent();
    }

    public function restore(int $id)
    {
        $patient = Patient::onlyTrashed()->findOrFail($id);
        $patient->restore();
        return $patient;
    }

    /**
     * Cada palabra debe aparecer en alguno de los campos. Sin distinguir acentos ni mayúsculas
     * ("lopez" encuentra "López"), aunque la base use una intercalación sensible a acentos.
     */
    private function searchWords($query, string $text, array $columns)
    {
        foreach (preg_split('/\s+/', trim($text)) as $word) {
            $like = '%'.str_replace(['%', '_', '['], ['[%]', '[_]', '[[]'], $word).'%';
            $query->where(function ($w) use ($columns, $like) {
                foreach ($columns as $col) {
                    $w->orWhereRaw("$col COLLATE Latin1_General_CI_AI LIKE ?", [$like]);
                }
            });
        }
        return $query;
    }

    /** Recepción no ve antecedentes clínicos. */
    private function shape(Request $request, Patient $patient): Patient
    {
        return $request->user()->isDoctor() ? $patient : $patient->makeHidden(Patient::CLINICAL);
    }

    private function validated(Request $request): array
    {
        $rules = [
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:150',
            'birth_date' => 'nullable|date|before_or_equal:today',
            'sex' => 'nullable|in:F,M,O',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:150',
            'address' => 'nullable|string|max:255',
            'occupation' => 'nullable|string|max:100',
            'curp' => ['nullable', 'string', 'size:18', 'regex:/^[A-Za-z0-9]+$/'],
            'emergency_contact' => 'nullable|string|max:150',
            'emergency_phone' => 'nullable|string|max:30',
        ];
        if ($request->user()->isDoctor()) {
            $rules['blood_type'] = 'nullable|in:A+,A-,B+,B-,AB+,AB-,O+,O-';
            foreach (array_diff(Patient::CLINICAL, ['blood_type']) as $f) {
                $rules[$f] = 'nullable|string|max:4000';
            }
        }
        $data = $request->validate($rules);
        if (! empty($data['curp'])) $data['curp'] = strtoupper($data['curp']);
        return $data;
    }
}
