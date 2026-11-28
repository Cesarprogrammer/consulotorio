<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Esquema del consultorio (un solo consultorio).
 * SQL Server no permite varias rutas de ON DELETE CASCADE, así que solo los renglones "hijos"
 * (partidas de receta) hacen cascada; el resto es NO ACTION y los pacientes se archivan (soft delete).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('recepcion'); // medico, recepcion
            $table->string('phone', 30)->nullable();
            $table->string('specialty', 100)->nullable();
            $table->string('professional_license', 30)->nullable(); // cédula profesional
            $table->boolean('is_active')->default(true);
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('clinic_name', 150)->default('Consultorio Médico');
            $table->string('address', 255)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->unsignedSmallInteger('slot_minutes')->default(15); // intervalo de la agenda
            $table->text('prescription_footer')->nullable();
            $table->timestamps();
        });

        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->string('first_name', 100);
            $table->string('last_name', 150);
            $table->date('birth_date')->nullable();
            $table->string('sex', 1)->nullable(); // F, M, O
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('occupation', 100)->nullable();
            $table->string('curp', 18)->nullable();
            $table->string('emergency_contact', 150)->nullable();
            $table->string('emergency_phone', 30)->nullable();
            // Antecedentes (solo los ve el médico)
            $table->string('blood_type', 5)->nullable();
            $table->text('allergies')->nullable();
            $table->text('chronic_conditions')->nullable();
            $table->text('current_medications')->nullable();
            $table->text('personal_history')->nullable();
            $table->text('surgical_history')->nullable();
            $table->text('family_history')->nullable();
            $table->text('gyneco_history')->nullable();
            $table->text('habits')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['last_name', 'first_name']);
        });

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('description', 255)->nullable();
            $table->decimal('price', 12, 2)->default(0);
            $table->unsignedSmallInteger('duration_minutes')->default(30);
            $table->string('color', 20)->default('#1E4FD8');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('schedules', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('day_of_week'); // 0 = domingo … 6 = sábado
            $table->string('start_time', 5); // HH:MM
            $table->string('end_time', 5);
            $table->timestamps();
        });

        Schema::create('schedule_blocks', function (Blueprint $table) {
            $table->id();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('reason', 150)->nullable();
            $table->timestamps();
        });

        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained();
            $table->foreignId('service_id')->nullable()->constrained();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('status', 15)->default('programada'); // programada, confirmada, en_espera, en_consulta, atendida, cancelada, no_asistio
            $table->string('reason', 255)->nullable();
            $table->text('notes')->nullable();
            $table->decimal('price', 12, 2)->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->index('starts_at');
            $table->index(['patient_id', 'starts_at']);
        });

        Schema::create('consultations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained();
            $table->foreignId('appointment_id')->nullable()->constrained();
            $table->foreignId('user_id')->constrained(); // médico que atendió
            $table->dateTime('date');
            $table->string('reason', 255)->nullable();           // motivo de consulta
            $table->text('current_illness')->nullable();         // padecimiento actual
            // Signos vitales
            $table->decimal('weight', 6, 2)->nullable();         // kg
            $table->decimal('height', 5, 2)->nullable();         // cm
            $table->decimal('temperature', 4, 1)->nullable();    // °C
            $table->unsignedSmallInteger('systolic')->nullable();
            $table->unsignedSmallInteger('diastolic')->nullable();
            $table->unsignedSmallInteger('heart_rate')->nullable();
            $table->unsignedSmallInteger('respiratory_rate')->nullable();
            $table->unsignedTinyInteger('oxygen_saturation')->nullable();
            $table->unsignedSmallInteger('glucose')->nullable(); // mg/dL
            $table->text('physical_exam')->nullable();
            $table->text('diagnosis')->nullable();
            $table->text('treatment')->nullable();               // plan
            $table->text('indications')->nullable();             // indicaciones generales de la receta
            $table->text('notes')->nullable();
            $table->date('next_visit')->nullable();
            $table->timestamps();
            $table->index(['patient_id', 'date']);
        });

        Schema::create('prescription_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultation_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('medication', 200);   // nombre y presentación
            $table->string('dose', 100)->nullable();
            $table->string('route', 50)->nullable();
            $table->string('frequency', 100)->nullable();
            $table->string('duration', 100)->nullable();
            $table->string('instructions', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->nullable()->constrained();
            $table->foreignId('appointment_id')->nullable()->constrained();
            $table->decimal('amount', 12, 2);
            $table->string('method', 15)->default('efectivo'); // efectivo, tarjeta, transferencia
            $table->date('paid_at');
            $table->string('concept', 200)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->timestamps();
            $table->index('paid_at');
        });
    }

    public function down(): void
    {
        foreach (['payments', 'prescription_items', 'consultations', 'appointments', 'schedule_blocks', 'schedules', 'services', 'patients', 'settings'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'phone', 'specialty', 'professional_license', 'is_active']);
        });
    }
};
