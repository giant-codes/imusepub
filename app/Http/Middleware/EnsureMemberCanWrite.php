<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EnsureMemberCanWrite
{
    public function handle(Request $request, Closure $next)
    {
        $state = DB::table('user_profile_details')->where('user_id', $request->user()->id)->value('account_status');
        abort_if($state === 'restricted', 403, 'Your account is currently restricted from posting and interacting.');
        return $next($request);
    }
}
