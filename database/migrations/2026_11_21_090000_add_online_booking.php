<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Agenda en línea: el paciente reserva desde una página pública. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->string('source', 12)->default('consultorio'); // consultorio, en_linea
            $table->string('public_token', 64)->nullable();       // enlace del paciente para ver/cancelar/cambiar
            $table->dateTime('seen_at')->nullable();               // el consultorio ya vio la reserva en línea
            $table->index('public_token');
        });

        Schema::table('services', function (Blueprint $table) {
            $table->boolean('online')->default(true); // se puede reservar en línea
        });

        Schema::table('settings', function (Blueprint $table) {
            $table->boolean('online_enabled')->default(true);
            $table->unsignedSmallInteger('online_min_hours')->default(2);    // anticipación mínima
            $table->unsignedSmallInteger('online_max_days')->default(30);    // hasta cuántos días adelante
            $table->unsignedSmallInteger('online_cancel_hours')->default(4); // hasta cuántas horas antes puede cancelar/cambiar
            $table->unsignedTinyInteger('online_max_per_phone')->default(2); // citas futuras en línea por teléfono
            $table->text('online_message')->nullable();                      // indicaciones para el paciente
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropIndex(['public_token']);
            $table->dropColumn(['source', 'public_token', 'seen_at']);
        });
        Schema::table('services', fn (Blueprint $t) => $t->dropColumn('online'));
        Schema::table('settings', fn (Blueprint $t) => $t->dropColumn(['online_enabled', 'online_min_hours', 'online_max_days', 'online_cancel_hours', 'online_max_per_phone', 'online_message']));
    }
};
