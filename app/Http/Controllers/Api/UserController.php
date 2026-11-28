<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Usuarios del consultorio (los administra el médico). */
class UserController extends Controller
{
    public function index()
    {
        return User::orderBy('name')->get();
    }

    public function store(Request $request)
    {
        return response()->json(User::create($this->validated($request)), 201);
    }

    public function update(Request $request, User $user)
    {
        $data = $this->validated($request, $user);
        if ($user->id === $request->user()->id && (($data['role'] ?? 'medico') !== 'medico' || ! ($data['is_active'] ?? true))) {
            return response()->json(['message' => 'No puedes quitarte el rol de médico ni desactivarte a ti mismo.'], 422);
        }
        $user->update($data);
        return $user;
    }

    public function destroy(Request $request, User $user)
    {
        if ($user->id === $request->user()->id) {
            return response()->json(['message' => 'No puedes eliminar tu propio usuario.'], 422);
        }
        // Si ya atendió consultas o registró movimientos, solo se desactiva para conservar el historial.
        $hasHistory = Consultation::where('user_id', $user->id)->exists()
            || Payment::where('user_id', $user->id)->exists()
            || Appointment::where('created_by', $user->id)->exists();
        if ($hasHistory) {
            $user->update(['is_active' => false]);
            $user->tokens()->delete();
            return response()->json(['message' => 'El usuario tiene historial; se desactivó en lugar de eliminarse.', 'user' => $user]);
        }
        $user->tokens()->delete();
        $user->delete();
        return response()->noContent();
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'email' => ['required', 'email', 'max:150', Rule::unique('users')->ignore($user?->id)],
            'role' => ['required', Rule::in(User::ROLES)],
            'phone' => 'nullable|string|max:30',
            'specialty' => 'nullable|string|max:100',
            'professional_license' => 'nullable|string|max:30',
            'is_active' => 'boolean',
            'color' => 'nullable|string|max:20',
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8'],
        ]);
        if (empty($data['password'])) unset($data['password']);
        return $data;
    }
}
