<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\DocumentMail;
use App\Models\Consultation;
use App\Models\Payment;
use App\Models\Setting;
use App\Support\NumberToWords;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Receta y recibo en PDF: ver/descargar, enlace temporal para WhatsApp y envío por correo.
 * La receta (datos clínicos) solo la genera el médico; el recibo también recepción.
 */
class DocumentController extends Controller
{
    /** Días que dura el enlace que se manda por WhatsApp. */
    public const LINK_DAYS = 7;
    /** Media carta horizontal (8.5 × 5.5 in) en puntos. */
    private const HALF_LETTER = [0, 0, 612, 396];

    public function pdf(Request $request, string $type, int $id)
    {
        [$pdf, $name] = $this->build($request, $type, $id);
        return $request->boolean('download') ? $pdf->download($name) : $pdf->stream($name);
    }

    /** Enlace firmado y temporal para que el paciente descargue el PDF sin iniciar sesión. */
    public function link(Request $request, string $type, int $id)
    {
        $this->build($request, $type, $id); // valida permisos y existencia
        $expires = Carbon::now()->addDays(self::LINK_DAYS);
        $url = URL::temporarySignedRoute('public.document', $expires, array_filter([
            'type' => $type, 'id' => $id,
            'dx' => $type === 'receta' ? (int) $request->boolean('dx', true) : null,
            'size' => $type === 'receta' ? $this->size($request) : null,
        ], fn ($v) => $v !== null));
        return ['url' => $url, 'expires_at' => $expires->format('Y-m-d'), 'days' => self::LINK_DAYS];
    }

    public function email(Request $request, string $type, int $id)
    {
        $data = $request->validate([
            'email' => 'required|email:rfc|max:150',
            'save_email' => 'boolean',
            'message' => 'nullable|string|max:1000',
        ], ['email.email' => 'Escribe un correo válido.']);
        [$pdf, $name, $model] = $this->build($request, $type, $id);
        $patient = $model->patient;
        $settings = Setting::current();

        Mail::to($data['email'])->send(new DocumentMail(
            subjectLine: ($type === 'receta' ? 'Tu receta' : 'Tu recibo de pago').' · '.$settings->clinic_name,
            patientName: $patient?->first_name,
            documentLabel: $type === 'receta' ? 'la receta de tu consulta del '.$model->date->translatedFormat('j \d\e F') : 'el recibo de tu pago del '.$model->paid_at->translatedFormat('j \d\e F'),
            note: $data['message'] ?? null,
            settings: $settings,
            pdf: $pdf->output(),
            fileName: $name,
            replyAddress: $settings->email,
        ));

        if (($data['save_email'] ?? false) && $patient && ! $patient->email) {
            $patient->update(['email' => $data['email']]);
        }

        return [
            'message' => "Enviado a {$data['email']}",
            // En desarrollo (MAIL_MAILER=log) el correo solo se escribe en storage/logs
            'test_mode' => in_array(config('mail.default'), ['log', 'array']),
        ];
    }

    /** Descarga pública con enlace firmado (lo que recibe el paciente por WhatsApp). */
    public function publicPdf(Request $request, string $type, int $id)
    {
        [$pdf, $name] = $this->build($request, $type, $id, public: true);
        return $pdf->stream($name);
    }

    /** @return array{0: \Barryvdh\DomPDF\PDF, 1: string, 2: Consultation|Payment} */
    private function build(Request $request, string $type, int $id, bool $public = false): array
    {
        $settings = Setting::current();

        if ($type === 'receta') {
            abort_unless($public || $request->user()?->isDoctor(), 403, 'Solo el médico puede compartir recetas.');
            $c = Consultation::with(['items', 'patient', 'doctor:id,name,specialty,professional_license,phone'])->findOrFail($id);
            $patient = $c->patient;
            $allergies = $patient->allergies && ! preg_match('/negad|ningun|^no$/iu', trim($patient->allergies)) ? $patient->allergies : null;
            $pdf = Pdf::loadView('pdf.prescription', [
                'c' => $c, 'patient' => $patient, 'doctor' => $c->doctor, 's' => $settings,
                'vitals' => $this->vitals($c), 'allergies' => $allergies, 'showDx' => $request->boolean('dx', true),
            ])->setPaper($this->size($request) === 'letter' ? 'letter' : self::HALF_LETTER);
            $name = 'receta-'.Str::slug($patient->full_name).'-'.$c->date->format('Y-m-d').'.pdf';
            return [$pdf, $name, $c];
        }

        abort_unless($type === 'recibo', 404);
        $p = Payment::with(['patient', 'user:id,name', 'appointment:id,user_id,service_id,starts_at', 'appointment.doctor:id,name,specialty', 'appointment.service:id,name'])->findOrFail($id);
        $pdf = Pdf::loadView('pdf.receipt', [
            'p' => $p, 's' => $settings, 'folio' => self::folio($p),
            'words' => NumberToWords::pesos($p->amount),
            'method' => ['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transferencia'][$p->method] ?? $p->method,
        ])->setPaper(self::HALF_LETTER);
        $name = 'recibo-'.self::folio($p).($p->patient ? '-'.Str::slug($p->patient->full_name) : '').'.pdf';
        return [$pdf, $name, $p];
    }

    public static function folio(Payment $p): string
    {
        return 'R-'.str_pad((string) $p->id, 5, '0', STR_PAD_LEFT);
    }

    private function size(Request $request): string
    {
        return $request->input('size') === 'letter' ? 'letter' : 'half';
    }

    private function vitals(Consultation $v): string
    {
        return implode(' · ', array_filter([
            $v->weight ? "Peso {$v->weight} kg" : null, $v->height ? "Talla {$v->height} cm" : null, $v->bmi ? "IMC {$v->bmi}" : null,
            $v->systolic ? "TA {$v->systolic}/{$v->diastolic} mmHg" : null, $v->heart_rate ? "FC {$v->heart_rate} lpm" : null,
            $v->respiratory_rate ? "FR {$v->respiratory_rate} rpm" : null, $v->temperature ? "Temp {$v->temperature} °C" : null,
            $v->oxygen_saturation ? "SpO2 {$v->oxygen_saturation}%" : null, $v->glucose ? "Glu {$v->glucose} mg/dL" : null,
        ]));
    }
}
