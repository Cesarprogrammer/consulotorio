<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Horario de atención: uno o varios rangos por día de la semana (0 = domingo). */
class Schedule extends Model
{
    protected $fillable = ['user_id', 'day_of_week', 'start_time', 'end_time'];

    protected $casts = ['day_of_week' => 'integer', 'user_id' => 'integer'];

    public function doctor() { return $this->belongsTo(User::class, 'user_id'); }
}
