<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pacientes que quieren un horario antes ("si se libera algo el martes, avísenme")
        Schema::create('waitlist_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained();
            $table->foreignId('service_id')->nullable()->constrained();
            $table->foreignId('user_id')->nullable()->constrained(); // médico preferido (null = cualquiera)
            $table->date('date_from');
            $table->date('date_to')->nullable();
            $table->string('days', 20)->nullable();             // días de la semana "1,2,4" (0 = domingo); null = cualquiera
            $table->string('part', 10)->default('cualquiera');  // cualquiera, manana, tarde
            $table->string('notes', 255)->nullable();
            $table->string('status', 12)->default('activa');    // activa, agendada, descartada
            $table->dateTime('offered_at')->nullable();         // última vez que se le ofreció un horario
            $table->foreignId('appointment_id')->nullable()->constrained();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->index(['status', 'date_from']);
        });

        // Huecos liberados que el personal decidió no ofrecer
        Schema::table('appointments', function (Blueprint $table) {
            $table->dateTime('opening_closed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('waitlist_entries');
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn('opening_closed_at');
        });
    }
};
