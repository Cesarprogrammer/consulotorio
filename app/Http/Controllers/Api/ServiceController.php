<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Service;
use Illuminate\Http\Request;

class ServiceController extends Controller
{
    public function index()
    {
        return Service::orderBy('id')->get(); // en el orden en que se crearon: el primero es el predeterminado al agendar
    }

    public function store(Request $request)
    {
        return response()->json(Service::create($this->validated($request)), 201);
    }

    public function update(Request $request, Service $service)
    {
        $service->update($this->validated($request));
        return $service;
    }

    public function destroy(Service $service)
    {
        if (Appointment::where('service_id', $service->id)->exists()) {
            return response()->json(['message' => 'El servicio ya tiene citas. Desactívalo en lugar de eliminarlo.'], 422);
        }
        $service->delete();
        return response()->noContent();
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
            'price' => 'required|numeric|min:0',
            'duration_minutes' => 'required|integer|between:5,480',
            'color' => 'nullable|string|max:20',
            'is_active' => 'boolean',
            'online' => 'boolean',
        ]);
    }
}
