<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\User;
use App\Services\FeatureManager;
use App\Support\AuthDomain;
use App\Support\Installation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** Primeira instalação: cria conta + Superadmin uma única vez. Depois, 404. */
class InstallController extends Controller
{
    public function show(): Response
    {
        abort_if(Installation::done(), 404);
        $db = ['ok' => true, 'driver' => config('database.default'), 'error' => null];
        try {
            DB::connection()->getPdo();
            DB::table('migrations')->count();
        } catch (\Throwable $e) {
            $db = ['ok' => false, 'driver' => config('database.default'), 'error' => 'Banco indisponível ou sem migrations: '.$e->getMessage()];
        }

        return Inertia::render('Install', ['database' => $db]);
    }

    public function store(Request $request, FeatureManager $features)
    {
        abort_if(Installation::done(), 404);
        $data = $request->validate([
            'company' => ['required', 'string', 'max:150'],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $lock = Cache::lock('install', 30);
        abort_unless($lock->get(), 409, 'Instalação em andamento.');
        try {
            DB::transaction(function () use ($data, $features) {
                abort_if(User::withTrashed()->where('is_superadmin', true)->lockForUpdate()->exists(), 404);
                $plan = Plan::firstOrCreate(['name' => 'Interno'], ['price' => 0, 'cycle' => 'monthly', 'active' => false]);
                $account = Account::create(['name' => $data['company'], 'email' => $data['email'], 'plan_id' => $plan->id, 'status' => 'active']);
                User::create([
                    'account_id' => $account->id,
                    'name' => $data['name'],
                    'email' => mb_strtolower($data['email']),
                    'password' => $data['password'],
                    'role' => 'admin',
                    'is_superadmin' => true,
                    'status' => 'active',
                    'email_verified_at' => now(),
                ]);
                Setting::put('installed_at', now()->toIso8601String());
                Setting::put('app.name', config('app.name'));
                $features->sync();
            });
        } finally {
            $lock->release();
        }
        Installation::reset();

        if (AuthDomain::enabled()) {
            return AuthDomain::away(AuthDomain::entryUrl());
        }

        return redirect()->route('login')->with('status', 'Instalação concluída. Entre com o e-mail e a senha que você criou.');
    }
}
