<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Patient extends Model
{
    use SoftDeletes;

    /** Antecedentes clínicos: solo los ve y edita el médico. */
    public const CLINICAL = [
        'blood_type', 'allergies', 'chronic_conditions', 'current_medications', 'personal_history',
        'surgical_history', 'family_history', 'gyneco_history', 'habits', 'notes',
    ];

    protected $fillable = [
        'first_name', 'last_name', 'birth_date', 'sex', 'phone', 'email', 'address', 'occupation', 'curp',
        'emergency_contact', 'emergency_phone', ...self::CLINICAL,
    ];

    protected $casts = ['birth_date' => 'date:Y-m-d'];

    protected $appends = ['full_name', 'age'];

    public function appointments() { return $this->hasMany(Appointment::class); }
    public function consultations() { return $this->hasMany(Consultation::class); }
    public function payments() { return $this->hasMany(Payment::class); }
    public function files() { return $this->hasMany(PatientFile::class); }

    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function getAgeAttribute(): ?int
    {
        return $this->birth_date ? (int) $this->birth_date->diffInYears(Carbon::today()) : null;
    }
}
