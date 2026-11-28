<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PaymentController extends Controller
{
    public function index(Request $request)
    {
        $from = $request->input('from', Carbon::today()->startOfMonth()->toDateString());
        $to = $request->input('to', Carbon::today()->toDateString());
        $base = Payment::query()->whereBetween('payments.paid_at', [$from, $to])
            ->when($request->filled('method'), fn ($q) => $q->where('payments.method', $request->method))
            ->when($request->filled('patient_id'), fn ($q) => $q->where('payments.patient_id', $request->patient_id))
            ->when($request->filled('doctor_id'), fn ($q) => $q->whereHas('appointment', fn ($a) => $a->where('user_id', $request->doctor_id)));

        $byMethod = (clone $base)->selectRaw('method, SUM(amount) AS total, COUNT(*) AS n')->groupBy('method')->get()
            ->mapWithKeys(fn ($r) => [$r->method => ['total' => round((float) $r->total, 2), 'count' => (int) $r->n]]);

        return [
            'from' => $from,
            'to' => $to,
            'items' => (clone $base)->with(['patient:id,first_name,last_name,phone,email', 'user:id,name', 'appointment:id,starts_at,user_id', 'appointment.doctor:id,name,color'])
                ->orderByDesc('paid_at')->orderByDesc('id')->limit(500)->get(),
            'total' => round($byMethod->sum('total'), 2),
            'by_method' => $byMethod,
            'by_doctor' => (clone $base)->leftJoin('appointments', 'appointments.id', '=', 'payments.appointment_id')
                ->leftJoin('users', 'users.id', '=', 'appointments.user_id')
                ->groupBy('users.id', 'users.name', 'users.color')
                ->selectRaw("users.id, COALESCE(users.name, 'Sin médico') AS name, users.color, SUM(payments.amount) AS total, COUNT(*) AS n")
                ->orderByDesc('total')->get()
                ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'color' => $r->color, 'total' => round((float) $r->total, 2), 'count' => (int) $r->n]),
        ];
    }

    public function store(Request $request)
    {
        $payment = Payment::create($this->validated($request) + ['user_id' => $request->user()->id]);
        return response()->json($payment->load('patient:id,first_name,last_name,phone,email'), 201);
    }

    public function update(Request $request, Payment $payment)
    {
        $payment->update($this->validated($request));
        return $payment->load('patient:id,first_name,last_name,phone,email');
    }

    public function destroy(Payment $payment)
    {
        $payment->delete();
        return response()->noContent();
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'patient_id' => 'nullable|exists:patients,id',
            'appointment_id' => 'nullable|exists:appointments,id',
            'amount' => 'required|numeric|gt:0',
            'method' => ['required', Rule::in(Payment::METHODS)],
            'paid_at' => 'required|date',
            'concept' => 'nullable|string|max:200',
            'notes' => 'nullable|string|max:2000',
        ]);
    }
}
