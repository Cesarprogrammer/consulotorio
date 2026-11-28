<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Periodo sin atención (vacaciones, congreso, día festivo...). */
class ScheduleBlock extends Model
{
    protected $fillable = ['user_id', 'starts_at', 'ends_at', 'reason'];

    protected $casts = [
        'starts_at' => 'datetime:Y-m-d H:i',
        'ends_at' => 'datetime:Y-m-d H:i',
        'user_id' => 'integer',
    ];
}
