<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ModuleReview;
use App\Services\Review\ModuleReviewService;
use App\Services\Review\ReviewTarget;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** "Revisar módulo" (Funcionalidades) e "Revisar integração" (Integrações); exige o módulo Sistema: a revisão altera o código local. */
class ModuleReviewController extends Controller
{
    public function store(Request $request, ModuleReviewService $reviews): RedirectResponse
    {
        $data = $request->validate(['key' => ['required', 'string', 'max:100', function (string $attr, mixed $value, \Closure $fail) {
            if (! ReviewTarget::find((string) $value)) {
                $fail('Módulo ou integração não encontrado.');
            }
        }]]);
        $review = $reviews->start($request->user(), $data['key']);
        ActivityLog::record('module_review_started', null, ['key' => $data['key'], 'review' => $review->id], $data['key']);

        return back()->with('success', 'Revisão iniciada. Acompanhe o andamento pelo botão "Ver" da linha.');
    }

    public function show(ModuleReview $review, ModuleReviewService $reviews): JsonResponse
    {
        $reviews->reapStale();

        return response()->json($reviews->present($review->fresh()));
    }

    public function cancel(ModuleReview $review, ModuleReviewService $reviews): RedirectResponse
    {
        $reviews->cancel($review);
        ActivityLog::record('module_review_canceled', null, ['key' => $review->feature_key, 'review' => $review->id], $review->feature_key);

        return back()->with('success', 'Cancelamento solicitado: a revisão para no próximo passo.');
    }
}
