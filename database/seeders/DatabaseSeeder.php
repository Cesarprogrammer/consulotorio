<?php

namespace Database\Seeders;

use App\Models\Schedule;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Datos iniciales del consultorio (sin pacientes).
 *   Médico:    medico@consultorio.test    / consultorio123
 *   Recepción: recepcion@consultorio.test / consultorio123
 * Cambia nombres y contraseñas desde "Mi perfil" y "Usuarios".
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $doctor = User::create(['name' => 'Dr. Médico Titular', 'color' => '#0E7490', 'email' => 'medico@consultorio.test', 'password' => 'consultorio123',
            'role' => 'medico', 'specialty' => 'Medicina General', 'professional_license' => '']);
        User::create(['name' => 'Recepción', 'email' => 'recepcion@consultorio.test', 'password' => 'consultorio123', 'role' => 'recepcion']);

        Setting::create(['clinic_name' => 'Consultorio Médico', 'slot_minutes' => 15,
            'prescription_footer' => 'En caso de reacción adversa suspenda el medicamento y acuda a consulta.']);

        foreach ([
            ['Consulta general', 500, 30, '#1E4FD8'],
            ['Consulta de primera vez', 600, 45, '#0F9D8A'],
            ['Revisión / seguimiento', 350, 20, '#7C3AED'],
            ['Certificado médico', 250, 15, '#D97706'],
        ] as [$name, $price, $min, $color]) {
            Service::create(['name' => $name, 'price' => $price, 'duration_minutes' => $min, 'color' => $color]);
        }

        // Lunes a viernes 9–14 y 16–19; sábado 9–13
        foreach (range(1, 5) as $d) {
            Schedule::create(['user_id' => $doctor->id, 'day_of_week' => $d, 'start_time' => '09:00', 'end_time' => '14:00']);
            Schedule::create(['user_id' => $doctor->id, 'day_of_week' => $d, 'start_time' => '16:00', 'end_time' => '19:00']);
        }
        Schedule::create(['user_id' => $doctor->id, 'day_of_week' => 6, 'start_time' => '09:00', 'end_time' => '13:00']);
    }
}
