<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class PatientFile extends Model
{
    public const CATEGORIES = ['laboratorio', 'imagen', 'electro', 'reporte', 'foto', 'otro'];

    protected $fillable = ['patient_id', 'consultation_id', 'user_id', 'category', 'title', 'study_date', 'notes',
        'original_name', 'path', 'thumb_path', 'mime', 'size'];

    protected $casts = [
        'study_date' => 'date:Y-m-d',
        'size' => 'integer',
        'patient_id' => 'integer',
        'consultation_id' => 'integer',
        'user_id' => 'integer',
    ];

    /** Las rutas internas no se exponen al navegador. */
    protected $hidden = ['path', 'thumb_path'];

    protected $appends = ['has_thumb'];

    public function patient() { return $this->belongsTo(Patient::class)->withTrashed(); }
    public function consultation() { return $this->belongsTo(Consultation::class); }
    public function user() { return $this->belongsTo(User::class); }

    public function getHasThumbAttribute(): bool
    {
        return (bool) $this->thumb_path;
    }

    protected static function booted(): void
    {
        // Al borrar el registro se borran también los archivos del disco.
        static::deleted(function (PatientFile $f) {
            Storage::disk('local')->delete(array_filter([$f->path, $f->thumb_path]));
        });
    }
}
