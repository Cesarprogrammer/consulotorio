<?php

use App\Http\Controllers\Api\AppointmentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ConsultationController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\WaitlistController;
use App\Http\Controllers\Api\PatientController;
use App\Http\Controllers\Api\PatientFileController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PublicBookingController;
use App\Http\Controllers\Api\ScheduleController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\SettingController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

// ---- Agenda en línea (pública, sin sesión) ----
Route::prefix('public')->group(function () {
    Route::middleware('throttle:public-read')->group(function () {
        Route::get('/booking', [PublicBookingController::class, 'info']);
        Route::get('/availability', [PublicBookingController::class, 'availability']);
        Route::get('/appointments/{token}', [PublicBookingController::class, 'show']);
        // Receta / recibo que el paciente abre desde el enlace de WhatsApp (firmado y con vencimiento)
        Route::get('/documents/{type}/{id}', [DocumentController::class, 'publicPdf'])
            ->middleware('signed')->whereIn('type', ['receta', 'recibo'])->whereNumber('id')->name('public.document');
    });
    Route::middleware('throttle:public-write')->group(function () {
        Route::post('/appointments', [PublicBookingController::class, 'store']);
        Route::post('/appointments/{token}/cancel', [PublicBookingController::class, 'cancel']);
        Route::post('/appointments/{token}/reschedule', [PublicBookingController::class, 'reschedule']);
    });
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::put('/me', [AuthController::class, 'updateProfile']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // ---- Médico y recepción ----
    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::get('/settings', [SettingController::class, 'show']);
    Route::get('/services', [ServiceController::class, 'index']);
    Route::get('/schedules', [ScheduleController::class, 'index']);
    Route::get('/availability', [ScheduleController::class, 'availability']);

    Route::get('/patients/search', [PatientController::class, 'search']);
    Route::post('/patients/{id}/restore', [PatientController::class, 'restore']);
    Route::apiResource('patients', PatientController::class);

    Route::patch('/appointments/{appointment}/status', [AppointmentController::class, 'status']);
    Route::post('/appointments/online/seen', [AppointmentController::class, 'markOnlineSeen']);
    Route::patch('/appointments/{appointment}/move', [AppointmentController::class, 'move']);
    Route::apiResource('appointments', AppointmentController::class)->except('show');

    Route::apiResource('payments', PaymentController::class)->except('show');

    // Lista de espera
    Route::get('/waitlist/summary', [WaitlistController::class, 'summary']);
    Route::get('/waitlist/matches', [WaitlistController::class, 'matches']);
    Route::post('/waitlist/{entry}/offered', [WaitlistController::class, 'offered']);
    Route::post('/waitlist/openings/{appointment}/close', [WaitlistController::class, 'closeOpening']);
    Route::apiResource('waitlist', WaitlistController::class)->except('show')->parameters(['waitlist' => 'entry']);

    // Receta y recibo en PDF (la receta valida dentro que sea médico)
    Route::middleware('throttle:30,1')->whereIn('type', ['receta', 'recibo'])->whereNumber('id')->group(function () {
        Route::get('/documents/{type}/{id}/pdf', [DocumentController::class, 'pdf']);
        Route::post('/documents/{type}/{id}/link', [DocumentController::class, 'link']);
        Route::post('/documents/{type}/{id}/email', [DocumentController::class, 'email']);
    });

    // ---- Solo médico ----
    Route::middleware('doctor')->group(function () {
        Route::post('/appointments/{appointment}/consultation', [AppointmentController::class, 'startConsultation']);
        Route::get('/consultations/medications', [ConsultationController::class, 'medications']);
        Route::get('/patients/{patient}/vitals', [ConsultationController::class, 'vitals']);
        Route::apiResource('consultations', ConsultationController::class)->only(['show', 'store', 'update']);

        // Estudios y archivos del expediente
        Route::get('/patients/{patient}/files', [PatientFileController::class, 'index']);
        Route::post('/patients/{patient}/files', [PatientFileController::class, 'store']);
        Route::put('/patient-files/{file}', [PatientFileController::class, 'update']);
        Route::delete('/patient-files/{file}', [PatientFileController::class, 'destroy']);
        Route::get('/patient-files/{file}/download', [PatientFileController::class, 'download']);
        Route::get('/patient-files/{file}/thumb', [PatientFileController::class, 'thumb']);

        Route::put('/settings', [SettingController::class, 'update']);
        Route::apiResource('services', ServiceController::class)->except(['index', 'show']);
        Route::put('/schedules', [ScheduleController::class, 'update']);
        Route::post('/schedule-blocks', [ScheduleController::class, 'storeBlock']);
        Route::delete('/schedule-blocks/{block}', [ScheduleController::class, 'destroyBlock']);
        Route::apiResource('users', UserController::class)->except('show');
    });
});
