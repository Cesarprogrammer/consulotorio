<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrescriptionItem extends Model
{
    protected $fillable = ['position', 'medication', 'dose', 'route', 'frequency', 'duration', 'instructions'];

    protected $casts = ['position' => 'integer'];
}
