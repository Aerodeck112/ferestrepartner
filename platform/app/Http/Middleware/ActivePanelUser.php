<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The panel's own rule for the routes outside it (/admin-files/...: customer attachments, CVs, update uploads):
 * a deactivated account, or one without a panel role, is refused even with a session that is still open.
 */
class ActivePanelUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user && method_exists($user, 'canAccessPanel') && $user->canAccessPanel(Filament::getPanel('admin')), 403);

        return $next($request);
    }
}
