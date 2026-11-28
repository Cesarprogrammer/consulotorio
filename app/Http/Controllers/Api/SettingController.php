<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    /** Datos del consultorio + médico titular (para encabezado de receta). */
    public function show()
    {
        return Setting::current()->toArray() + [
            'doctors' => User::where('role', 'medico')->where('is_active', true)->orderBy('id')
                ->get(['id', 'name', 'specialty', 'professional_license', 'phone', 'color']),
        ];
    }

    public function update(Request $request)
    {
        $setting = Setting::current();
        $setting->update($request->validate([
            'clinic_name' => 'required|string|max:150',
            'address' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:150',
            'slot_minutes' => 'required|integer|in:5,10,15,20,30,60',
            'prescription_footer' => 'nullable|string|max:1000',
            'online_enabled' => 'boolean',
            'online_min_hours' => 'integer|between:0,168',
            'online_max_days' => 'integer|between:1,180',
            'online_cancel_hours' => 'integer|between:0,168',
            'online_max_per_phone' => 'integer|between:1,10',
            'online_message' => 'nullable|string|max:1000',
        ]));
        return $this->show();
    }
}
