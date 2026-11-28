<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Estudios y archivos del expediente (laboratorios, radiografías, reportes, fotos clínicas). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained();
            $table->foreignId('consultation_id')->nullable()->constrained();
            $table->foreignId('user_id')->nullable()->constrained(); // quién lo subió
            $table->string('category', 20)->default('laboratorio');
            $table->string('title', 200);
            $table->date('study_date');                // fecha del estudio (no de la subida)
            $table->text('notes')->nullable();         // interpretación / hallazgos
            $table->string('original_name', 255);
            $table->string('path', 255);               // disco local privado (storage/app/private)
            $table->string('thumb_path', 255)->nullable();
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            $table->timestamps();
            $table->index(['patient_id', 'study_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_files');
    }
};
