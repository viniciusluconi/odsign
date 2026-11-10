<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ImpersonationController extends Controller
{
    public function start(Request $request, User $user)
    {
        $admin = $request->user();
        abort_if($user->id === $admin->id, 422);
        abort_if($user->is_superadmin, 422, 'Não é possível acessar como outro Superadmin.');
        ActivityLog::record('impersonate_start', $user, [], "{$admin->name} acessou como {$user->name}");
        Auth::login($user);
        $request->session()->put('impersonator_id', $admin->id);

        return redirect()->route('home')->with('success', "Você está acessando como {$user->name}.");
    }

    public function stop(Request $request)
    {
        $id = $request->session()->pull('impersonator_id');
        abort_unless($id && ($admin = User::find($id)) && $admin->is_superadmin, 403);
        ActivityLog::record('impersonate_stop', $request->user());
        Auth::login($admin);

        return redirect()->route('superadmin.dashboard')->with('success', 'De volta ao Superadmin.');
    }
}
