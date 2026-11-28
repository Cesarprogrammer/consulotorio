<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\Patient;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $now = Carbon::now();
        $today = Carbon::today();
        $monthStart = $today->copy()->startOfMonth();
        $prevStart = $monthStart->copy()->subMonth();

        $todayAppointments = Appointment::with(['patient:id,first_name,last_name,phone,birth_date', 'service:id,name,color', 'consultation:id,appointment_id', 'doctor:id,name,color'])
            ->withSum('payments', 'amount')
            ->whereBetween('starts_at', [$today, $today->copy()->endOfDay()])->orderBy('starts_at')->get();

        $sum = fn ($from, $to) => round((float) Payment::whereBetween('paid_at', [$from->toDateString(), $to->toDateString()])->sum('amount'), 2);

        // Citas atendidas (últimos 60 días) con saldo pendiente
        $unpaid = Appointment::with('patient:id,first_name,last_name')->withSum('payments', 'amount')
            ->where('status', 'atendida')->where('price', '>', 0)->where('starts_at', '>=', $today->copy()->subDays(60))
            ->orderByDesc('starts_at')->get()
            ->filter(fn ($a) => (float) $a->payments_sum_amount < $a->price)
            ->map(fn ($a) => ['id' => $a->id, 'patient' => $a->patient, 'starts_at' => $a->starts_at->format('Y-m-d H:i'),
                'price' => $a->price, 'paid' => (float) $a->payments_sum_amount, 'pending' => round($a->price - (float) $a->payments_sum_amount, 2)])
            ->values();

        // Ingresos de los últimos 6 meses
        $trend = [];
        for ($i = 5; $i >= 0; $i--) {
            $m = $monthStart->copy()->subMonths($i);
            $trend[] = ['month' => $m->format('Y-m'), 'total' => $sum($m, $m->copy()->endOfMonth())];
        }

        $data = [
            'today' => $todayAppointments,
            'next' => Appointment::with(['patient:id,first_name,last_name', 'service:id,name,color', 'doctor:id,name,color'])
                ->where('starts_at', '>', $today->copy()->endOfDay())->whereNotIn('status', Appointment::FREE)
                ->orderBy('starts_at')->limit(6)->get(),
            'week_count' => Appointment::whereBetween('starts_at', [$today, $today->copy()->addDays(7)->endOfDay()])->whereNotIn('status', Appointment::FREE)->count(),
            'income_today' => $sum($today, $today),
            'income_month' => $sum($monthStart, $today),
            'income_prev_month' => $sum($prevStart, $prevStart->copy()->endOfMonth()),
            'trend' => $trend,
            'patients_total' => Patient::count(),
            'patients_new_month' => Patient::where('created_at', '>=', $monthStart)->count(),
            'unpaid' => $unpaid,
            'online_new' => Appointment::with(['patient:id,first_name,last_name,phone', 'service:id,name,color', 'doctor:id,name'])
                ->where('source', 'en_linea')->whereNull('seen_at')->orderBy('starts_at')->limit(20)->get(),
            'birthdays' => Patient::whereNotNull('birth_date')->whereMonth('birth_date', $today->month)->whereDay('birth_date', $today->day)
                ->get(['id', 'first_name', 'last_name', 'phone', 'birth_date']),
            // Ingresos del mes por médico (según la cita cobrada)
            'income_by_doctor' => \App\Models\Payment::query()
                ->leftJoin('appointments', 'appointments.id', '=', 'payments.appointment_id')
                ->leftJoin('users', 'users.id', '=', 'appointments.user_id')
                ->whereBetween('payments.paid_at', [$monthStart->toDateString(), $today->toDateString()])
                ->groupBy('users.id', 'users.name', 'users.color')
                ->selectRaw("users.id, COALESCE(users.name, 'Sin médico') AS name, users.color, SUM(payments.amount) AS total")
                ->orderByDesc('total')->get()
                ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'color' => $r->color, 'total' => round((float) $r->total, 2)]),
            'month_stats' => [
                'attended' => Appointment::where('status', 'atendida')->whereBetween('starts_at', [$monthStart, $now])->count(),
                'no_show' => Appointment::where('status', 'no_asistio')->whereBetween('starts_at', [$monthStart, $now])->count(),
                'cancelled' => Appointment::where('status', 'cancelada')->whereBetween('starts_at', [$monthStart, $now])->count(),
            ],
            // Horarios cancelados que le sirven a alguien de la lista de espera
            'openings' => WaitlistController::openings(),
        ];

        if ($request->user()->isDoctor()) {
            // Pacientes con revisión indicada que aún no tienen cita
            $data['follow_ups'] = Consultation::with('patient:id,first_name,last_name,phone')
                ->whereBetween('next_visit', [$today->copy()->subDays(14)->toDateString(), $today->copy()->addDays(14)->toDateString()])
                ->whereNotExists(fn ($q) => $q->selectRaw(1)->from('appointments')
                    ->whereColumn('appointments.patient_id', 'consultations.patient_id')
                    ->where('appointments.starts_at', '>=', $today)->whereNotIn('appointments.status', Appointment::FREE))
                ->orderBy('next_visit')->limit(10)->get(['id', 'patient_id', 'next_visit', 'diagnosis']);
        }

        return $data;
    }
}
