<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckOperationAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!auth()->check()) {
            return redirect()->route('filament.operation.auth.login');
        }

        $access = \App\Models\OperationAccess::where('user_id', auth()->id())->first();
        
        if (!$access || !$access->can_access_operation) {
            abort(403, 'No tienes acceso al panel de operación');
        }

        return $next($request);
    }
}
