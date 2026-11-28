<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Appointment extends Model
{
    public const STATUSES = ['programada', 'confirmada', 'en_espera', 'en_consulta', 'atendida', 'cancelada', 'no_asistio'];
    /** Estados que liberan el horario. */
    public const FREE = ['cancelada', 'no_asistio'];
    /** Estados que se pueden mover arrastrando en la agenda. */
    public const MOVABLE = ['programada', 'confirmada'];

    protected $fillable = ['patient_id', 'service_id', 'user_id', 'starts_at', 'ends_at', 'status', 'reason', 'notes', 'price', 'cancel_reason', 'created_by', 'source', 'public_token', 'seen_at', 'opening_closed_at'];

    protected $casts = [
        'starts_at' => 'datetime:Y-m-d H:i',
        'ends_at' => 'datetime:Y-m-d H:i',
        'price' => 'float',
        'seen_at' => 'datetime',
        'opening_closed_at' => 'datetime',
        'user_id' => 'integer',
    ];

    public function patient() { return $this->belongsTo(Patient::class)->withTrashed(); }
    public function service() { return $this->belongsTo(Service::class); }
    public function doctor() { return $this->belongsTo(User::class, 'user_id'); }
    public function consultation() { return $this->hasOne(Consultation::class); }
    public function payments() { return $this->hasMany(Payment::class); }

    /** Citas activas que se traslapan con el rango dado. */
    public function scopeOverlapping($query, $from, $to, ?int $ignoreId = null)
    {
        return $query
            ->whereNotIn('status', self::FREE)
            ->where('starts_at', '<', $to)
            ->where('ends_at', '>', $from)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId));
    }
}
