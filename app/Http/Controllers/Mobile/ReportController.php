<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Services\Reports\EnvelopeReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Relatórios no app do celular (16/12/2026): os mesmos números e a série do site (EnvelopeReport). */
class ReportController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless(feature('reports', $request->user()), 403, 'Os relatórios não estão disponíveis para esta conta.');

        return response()->json(['data' => EnvelopeReport::build($request->user(), EnvelopeReport::days($request->input('days')))]);
    }
}
