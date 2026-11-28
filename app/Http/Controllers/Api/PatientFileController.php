<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Consultation;
use App\Models\Patient;
use App\Models\PatientFile;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Estudios del expediente. Solo médico (son datos clínicos). */
class PatientFileController extends Controller
{
    public const MAX_KB = 30720; // 30 MB por archivo
    public const MIMES = 'pdf,jpg,jpeg,png,webp,gif,heic,heif,bmp,tif,tiff,doc,docx,xls,xlsx,txt,dcm';

    public function index(int $patient)
    {
        return PatientFile::with(['consultation:id,date', 'user:id,name'])
            ->where('patient_id', $patient)
            ->orderByDesc('study_date')->orderByDesc('id')->get();
    }

    public function store(Request $request, int $patient)
    {
        $patient = Patient::withTrashed()->findOrFail($patient);
        $data = $request->validate([
            'files' => 'required|array|min:1|max:20',
            'files.*' => 'file|max:'.self::MAX_KB.'|mimes:'.self::MIMES,
            'category' => ['required', Rule::in(PatientFile::CATEGORIES)],
            'categories' => 'nullable|array',            // tipo por archivo (opcional)
            'categories.*' => ['nullable', Rule::in(PatientFile::CATEGORIES)],
            'title' => 'nullable|string|max:200',
            'study_date' => 'nullable|date|before_or_equal:today',
            'notes' => 'nullable|string|max:4000',
            'consultation_id' => 'nullable|integer',
        ], [
            'files.required' => 'Selecciona al menos un archivo.',
            'files.*.max' => 'Cada archivo puede pesar máximo 30 MB.',
            'files.*.mimes' => 'Formato no permitido. Usa PDF, imagen (JPG, PNG, HEIC…), Word, Excel o DICOM.',
        ]);
        $this->checkConsultation($data['consultation_id'] ?? null, $patient->id);

        $created = [];
        $stored = [];
        try {
            DB::transaction(function () use ($request, $patient, $data, &$created, &$stored) {
                $files = $request->file('files');
                foreach ($files as $i => $file) {
                    [$path, $thumb] = $this->storeFile($file, $patient->id);
                    $stored[] = $path;
                    if ($thumb) $stored[] = $thumb;

                    $title = $data['title'] ?? null;
                    if (! $title || count($files) > 1) {
                        // Varios archivos: el título común + nombre de cada archivo
                        $base = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                        $title = $title ? "$title — $base" : $base;
                    }

                    $created[] = PatientFile::create([
                        'patient_id' => $patient->id,
                        'consultation_id' => isset($data['consultation_id']) ? (int) $data['consultation_id'] : null,
                        'user_id' => $request->user()->id,
                        'category' => $data['categories'][$i] ?? $data['category'],
                        'title' => Str::limit($title, 197),
                        'study_date' => $data['study_date'] ?? Carbon::today()->toDateString(),
                        'notes' => $data['notes'] ?? null,
                        'original_name' => Str::limit($file->getClientOriginalName(), 250),
                        'path' => $path,
                        'thumb_path' => $thumb,
                        'mime' => $file->getMimeType() ?: 'application/octet-stream',
                        'size' => $file->getSize(),
                    ]);
                }
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($stored); // no dejar archivos huérfanos si algo falla
            throw $e;
        }

        return response()->json(collect($created)->map->load(['consultation:id,date', 'user:id,name']), 201);
    }

    public function update(Request $request, PatientFile $file)
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(PatientFile::CATEGORIES)],
            'title' => 'required|string|max:200',
            'study_date' => 'required|date|before_or_equal:today',
            'notes' => 'nullable|string|max:4000',
            'consultation_id' => 'nullable|integer',
        ]);
        $this->checkConsultation($data['consultation_id'] ?? null, $file->patient_id);
        $file->update($data);
        return $file->load(['consultation:id,date', 'user:id,name']);
    }

    public function destroy(PatientFile $file)
    {
        $file->delete();
        return response()->noContent();
    }

    /** Descarga o vista en línea (?inline=1) del archivo original. */
    public function download(Request $request, PatientFile $file)
    {
        abort_unless(Storage::disk('local')->exists($file->path), 404, 'El archivo ya no existe en el servidor.');
        $disposition = $request->boolean('inline') ? 'inline' : 'attachment';
        return Storage::disk('local')->response($file->path, $file->original_name, [
            'Content-Type' => $file->mime,
            'Cache-Control' => 'private, no-store',
        ], $disposition);
    }

    public function thumb(PatientFile $file)
    {
        abort_unless($file->thumb_path && Storage::disk('local')->exists($file->thumb_path), 404);
        return Storage::disk('local')->response($file->thumb_path, null, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=86400']);
    }

    // ------------------------------------------------------------------

    private function checkConsultation(?int $consultationId, int $patientId): void
    {
        if ($consultationId && ! Consultation::where('id', $consultationId)->where('patient_id', $patientId)->exists()) {
            throw ValidationException::withMessages(['consultation_id' => 'La consulta no pertenece a este paciente.']);
        }
    }

    /** Guarda el archivo con nombre aleatorio y genera miniatura si es imagen. */
    private function storeFile(UploadedFile $file, int $patientId): array
    {
        $dir = "patients/$patientId";
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'bin');
        $name = Str::uuid().'.'.$ext;
        $path = $file->storeAs($dir, $name, 'local');

        $thumb = null;
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp']) && function_exists('imagecreatefromstring')) {
            $thumb = $this->makeThumb($file->getRealPath(), "$dir/thumb_".pathinfo($name, PATHINFO_FILENAME).'.jpg');
        }
        return [$path, $thumb];
    }

    private function makeThumb(string $source, string $target, int $max = 360): ?string
    {
        try {
            $img = @imagecreatefromstring(file_get_contents($source));
            if (! $img) return null;
            // Respetar la orientación de fotos de celular (EXIF)
            if (function_exists('exif_read_data') && ($exif = @exif_read_data($source)) && ! empty($exif['Orientation'])) {
                $img = match ((int) $exif['Orientation']) {
                    3 => imagerotate($img, 180, 0), 6 => imagerotate($img, -90, 0), 8 => imagerotate($img, 90, 0), default => $img,
                };
            }
            [$w, $h] = [imagesx($img), imagesy($img)];
            $scale = min(1, $max / max($w, $h));
            $tw = max(1, (int) round($w * $scale));
            $th = max(1, (int) round($h * $scale));
            $out = imagecreatetruecolor($tw, $th);
            imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255)); // fondo blanco para PNG transparentes
            imagecopyresampled($out, $img, 0, 0, 0, 0, $tw, $th, $w, $h);
            ob_start();
            imagejpeg($out, null, 80);
            Storage::disk('local')->put($target, ob_get_clean());
            return $target;
        } catch (\Throwable) {
            return null; // sin miniatura no pasa nada: se muestra el ícono
        }
    }
}
