<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckAdminAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!auth()->check()) {
            return redirect()->route('filament.admin.auth.login');
        }

        $access = \App\Models\OperationAccess::where('user_id', auth()->id())->first();
        
        if ($access && !$access->can_access_admin) {
            abort(403, 'No tienes acceso al panel de administración');
        }

        return $next($request);
    }
}
