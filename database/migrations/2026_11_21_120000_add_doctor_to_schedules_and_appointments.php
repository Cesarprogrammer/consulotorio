<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Agenda por médico: cada turno, bloqueo (opcional) y cita pertenece a un médico.
 * El expediente sigue siendo del consultorio (compartido entre médicos).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('color', 20)->default('#0E7490'); // color en la agenda
        });
        Schema::table('schedules', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('id')->constrained(); // médico del turno
        });
        Schema::table('schedule_blocks', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('id')->constrained(); // null = todo el consultorio
        });
        Schema::table('appointments', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('service_id')->constrained(); // médico que atiende
            $table->index(['user_id', 'starts_at']);
        });

        // Lo existente se asigna al primer médico (hasta ahora había un solo médico)
        $doctor = DB::table('users')->where('role', 'medico')->orderBy('id')->value('id');
        if ($doctor) {
            DB::table('schedules')->whereNull('user_id')->update(['user_id' => $doctor]);
            DB::table('appointments')->whereNull('user_id')->update(['user_id' => $doctor]);
        }
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'starts_at']);
            $table->dropConstrainedForeignId('user_id');
        });
        Schema::table('schedule_blocks', fn (Blueprint $t) => $t->dropConstrainedForeignId('user_id'));
        Schema::table('schedules', fn (Blueprint $t) => $t->dropConstrainedForeignId('user_id'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('color'));
    }
};
