<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

/** Catálogo visual dos componentes (somente ambiente local). */
class DevUiController extends Controller
{
    public function __invoke(): Response
    {
        abort_unless(app()->environment('local', 'testing'), 404);

        return Inertia::render('Dev/Ui');
    }
}
