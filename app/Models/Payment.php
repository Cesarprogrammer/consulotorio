<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    public const METHODS = ['efectivo', 'tarjeta', 'transferencia'];

    protected $fillable = ['patient_id', 'appointment_id', 'amount', 'method', 'paid_at', 'concept', 'notes', 'user_id'];

    protected $casts = [
        'amount' => 'float',
        'paid_at' => 'date:Y-m-d',
    ];

    public function patient() { return $this->belongsTo(Patient::class)->withTrashed(); }
    public function appointment() { return $this->belongsTo(Appointment::class); }
    public function user() { return $this->belongsTo(User::class); }
}
