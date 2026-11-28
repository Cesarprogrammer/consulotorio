<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Datos del consultorio (un solo renglón). */
class Setting extends Model
{
    protected $fillable = ['clinic_name', 'address', 'phone', 'email', 'slot_minutes', 'prescription_footer',
        'online_enabled', 'online_min_hours', 'online_max_days', 'online_cancel_hours', 'online_max_per_phone', 'online_message'];

    protected $casts = [
        'slot_minutes' => 'integer',
        'online_enabled' => 'boolean',
        'online_min_hours' => 'integer',
        'online_max_days' => 'integer',
        'online_cancel_hours' => 'integer',
        'online_max_per_phone' => 'integer',
    ];

    public static function current(): self
    {
        return static::query()->first() ?? static::create([]);
    }
}
