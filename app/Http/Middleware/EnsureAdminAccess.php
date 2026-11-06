<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = Auth::guard('admin')->user();
        if (! $admin || ! $admin->active) {
            Auth::guard('admin')->logout();
            $request->session()->forget('url.intended');

            return redirect(app_url('admin/login'));
        }

        $request->attributes->set('quesvi_admin', $admin);
        if ($admin->password_change_required && ! $request->routeIs('admin.password.*')) {
            return redirect(app_url('admin/password'));
        }
        $name = (string) $request->route()?->getName();
        $allowed = match ($admin->role) {
            'super_admin' => true,
            'moderator' => $name === 'admin.dashboard' || str_starts_with($name, 'admin.moderation.') || str_starts_with($name, 'admin.reports.') || str_starts_with($name, 'admin.content.') || $name === 'admin.audit',
            'seo_manager' => $name === 'admin.dashboard' || str_starts_with($name, 'admin.seo.') || str_starts_with($name, 'admin.topics.') || $name === 'admin.audit',
            'support_admin' => $name === 'admin.dashboard' || $name === 'admin.users.index' || $name === 'admin.users.show' || str_starts_with($name, 'admin.messages.') || $name === 'admin.audit',
            default => false,
        };
        if (str_starts_with($name, 'admin.advertisements.') && $admin->role !== 'super_admin') {
            $allowed = false;
        }
        if (! $allowed && ! str_starts_with($name, 'admin.password.')) {
            abort(403, 'Your administrator role does not have access to this section.');
        }

        return $next($request);
    }
}
