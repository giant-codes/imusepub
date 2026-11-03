<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class TrackMemberSession
{
    public function handle(Request $request, Closure $next)
    {
        $id = $request->session()->getId();
        $userId = $request->user()->id;
        $record = DB::table('user_sessions')->where('user_id', $userId)->where('session_id', $id)->first();
        if (!$record && Auth::viaRemember()) {
            $recordId = DB::table('user_sessions')->insertGetId([
                'user_id'=>$userId, 'session_id'=>$id, 'ip_address'=>$request->ip(),
                'user_agent'=>mb_substr($request->userAgent() ?? '', 0, 255),
                'last_active'=>now(), 'expires_at'=>now()->addMinutes((int) config('session.lifetime')), 'created_at'=>now(),
            ]);
            $record = DB::table('user_sessions')->where('id', $recordId)->first();
        }
        if (!$record || ($record->expires_at && now()->gt($record->expires_at))) {
            DB::table('user_sessions')->where('user_id', $userId)->where('session_id', $id)->delete();
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            return app_json_request($request)
                ? response()->json(['error'=>'Your session has expired. Please sign in again.', 'login_url'=>url('/login')],401)
                : redirect(app_url('login'));
        }
        DB::table('user_sessions')->where('id', $record->id)->update(['last_active'=>now(), 'expires_at'=>now()->addMinutes((int) config('session.lifetime'))]);
        return $next($request);
    }
}
