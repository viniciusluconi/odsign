<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\User;
use App\Services\FeatureManager;
use App\Support\Installation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Primeira instalação: cria conta + Superadmin uma única vez. Depois, 404. */
class InstallController extends Controller
{
    public function show(): Response
    {
        $error = null;
        try {
            abort_if(Installation::done(), 404);
            DB::table('migrations')->count();
        } catch (HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            // O endereço e o nome do banco vêm na falha: ela vai só para o log, porque esta página é aberta.
            report($e);
            $error = 'O banco não respondeu ou ainda está sem as tabelas. Confira a conexão no .env e rode as migrações; o motivo está no log.';
        }

        return Inertia::render('Install', ['database' => ['ok' => $error === null, 'driver' => config('database.default'), 'error' => $error]]);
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
                abort_if(User::query()->where('is_superadmin', true)->lockForUpdate()->exists(), 404);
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

        return redirect()->route('login')->with('status', 'Instalação concluída. Entre com o e-mail e a senha que você criou.');
    }
}
