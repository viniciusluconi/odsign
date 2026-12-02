<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Services\Notifications\NotificationCenter;
use App\Support\MobileApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Central de notificações no app do celular: a mesma caixa do sino, só com os avisos de envelopes
 * (MobileApp::NOTIFICATION_TYPES), com o id do envelope para abrir a tela dele.
 */
class NotificationController extends Controller
{
    public function __construct(protected NotificationCenter $center) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'filter' => ['nullable', Rule::in(NotificationCenter::FILTERS)],
            'cursor' => ['nullable', 'string', 'max:40'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $user = $request->user();
        $feed = $this->center->feed($user, $data['filter'] ?? 'all', null, $data['cursor'] ?? null, (int) ($data['limit'] ?? NotificationCenter::PAGE), MobileApp::NOTIFICATION_TYPES);

        return response()->json([
            'data' => array_map(fn ($item) => $item + ['envelope_id' => MobileApp::envelopeIdFromUrl($item['url'] ?? null)], $feed['items']),
            'next' => $feed['next'],
            'summary' => $this->center->summary($user, MobileApp::NOTIFICATION_TYPES),
        ]);
    }

    public function summary(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->center->summary($request->user(), MobileApp::NOTIFICATION_TYPES)]);
    }

    /** Abriu a aba Notificações: o número no ícone e na aba zera; os avisos continuam não lidos. */
    public function seen(Request $request): JsonResponse
    {
        $this->center->markSeen($request->user(), MobileApp::NOTIFICATION_TYPES);

        return response()->json(['data' => $this->center->summary($request->user(), MobileApp::NOTIFICATION_TYPES)]);
    }

    /**
     * Lida, não lida ou excluir (de vez); com `all`, "Marcar todas como lidas" e "Excluir lidas". `archive` vale como
     * excluir para os apps já publicados.
     */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(NotificationCenter::ACTIONS)],
            'ids' => ['required_without:all', 'array', 'max:500'],
            'ids.*' => ['integer'],
            'all' => ['nullable', 'boolean'],
        ]);
        $user = $request->user();
        $all = (bool) ($data['all'] ?? false);
        $ids = $this->center->apply($user, $data['action'], $all ? null : array_values($data['ids'] ?? []), null, MobileApp::NOTIFICATION_TYPES);

        return response()->json(['ids' => $ids, 'data' => $this->center->summary($user, MobileApp::NOTIFICATION_TYPES)]);
    }
}
