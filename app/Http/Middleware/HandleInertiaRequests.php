<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        $user = $request->user();

        return [...parent::share($request),
            'auth' => ['user' => $user ? [
                'id' => $user->id, 'name' => $user->name, 'username' => $user->username, 'student_key' => $user->role === 'player' ? DB::table('player_profiles')->where('user_id', $user->id)->value('student_key') : null, 'role' => $user->role,
                'must_change_password' => $user->must_change_password,
            ] : null],
            'locale' => app()->getLocale(),
            'theme' => $user->theme ?? $request->session()->get('theme', 'light'),
            'status' => fn () => $request->session()->get('status'),
            'flash' => ['message' => fn () => $request->session()->get('message'), 'feedback_id' => fn () => $request->session()->has('message') ? (string) \Illuminate\Support\Str::uuid() : null, 'notice_unavailable' => fn () => $request->session()->get('notice_unavailable', false), 'credential_issued' => fn () => $request->session()->get('credential_issued', false), 'credential_username' => fn () => $request->session()->get('credential_username')],
            'copy' => fn () => trans('football'),
            'stageCopy' => fn () => trans('stage2'),
            'drawCopy' => fn () => trans('stage3'),
            'matchCopy' => fn () => trans('stage4'),
            'workspaceCopy' => fn () => trans('workspace'),
            'resultCopy' => fn () => trans('stage5'),
            'trainingCopy' => fn () => trans('stage7'),
            'noticeCopy' => fn () => trans('stage8'),
            'realtime' => $user && config('broadcasting.default') === 'reverb' ? ['key' => config('broadcasting.connections.reverb.key'), 'host' => config('services.reverb_public.host'), 'port' => config('services.reverb_public.port'), 'scheme' => config('services.reverb_public.scheme'), 'channel' => 'notices.'.$user->id.'.'.$user->auth_version] : null,
            'captain' => fn () => $user && $user->role === 'player' && DB::table('team_assignments')->where('user_id', $user->id)->where('kind', 'captain')->where('active_slot', 1)->exists(),
        ];
    }
}
