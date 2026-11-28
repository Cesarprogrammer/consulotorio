<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Consultation extends Model
{
    protected $fillable = [
        'patient_id', 'appointment_id', 'user_id', 'date', 'reason', 'current_illness',
        'weight', 'height', 'temperature', 'systolic', 'diastolic', 'heart_rate', 'respiratory_rate', 'oxygen_saturation', 'glucose',
        'physical_exam', 'diagnosis', 'treatment', 'indications', 'notes', 'next_visit',
    ];

    protected $casts = [
        'date' => 'datetime:Y-m-d H:i',
        'next_visit' => 'date:Y-m-d',
        'weight' => 'float',
        'height' => 'float',
        'temperature' => 'float',
        'systolic' => 'integer',
        'diastolic' => 'integer',
        'heart_rate' => 'integer',
        'respiratory_rate' => 'integer',
        'oxygen_saturation' => 'integer',
        'glucose' => 'integer',
    ];

    protected $appends = ['bmi'];

    public function patient() { return $this->belongsTo(Patient::class)->withTrashed(); }
    public function appointment() { return $this->belongsTo(Appointment::class); }
    public function doctor() { return $this->belongsTo(User::class, 'user_id'); }
    public function items() { return $this->hasMany(PrescriptionItem::class)->orderBy('position'); }
    public function files() { return $this->hasMany(PatientFile::class); }

    /** Índice de masa corporal (kg / m²). */
    public function getBmiAttribute(): ?float
    {
        return $this->weight && $this->height ? round($this->weight / pow($this->height / 100, 2), 1) : null;
    }
}
