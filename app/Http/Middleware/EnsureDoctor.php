<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Solo el médico puede ver expedientes clínicos y administrar el consultorio. */
class EnsureDoctor
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->user()?->isDoctor()) {
            return response()->json(['message' => 'Esta sección es solo para el médico.'], 403);
        }
        return $next($request);
    }
}
