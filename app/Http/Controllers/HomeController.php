<?php

namespace App\Http\Controllers;

use App\Models\Envelope;
use App\Support\Presenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $u = $request->user();
        $mine = Envelope::envelopes()->where(fn ($w) => $w->where('sender_id', $u->id)
            ->orWhereHas('recipients', fn ($r) => $r->where('email', $u->email)->where('status', '!=', 'created')));

        $tasks = Envelope::envelopes()->whereIn('status', ['sent', 'delivered'])->with(['recipients', 'sender'])
            ->whereHas('recipients', fn ($r) => $r->where('email', $u->email)->whereIn('status', ['sent', 'delivered']))
            ->latest('updated_at')->limit(5)->get()
            ->filter(fn ($e) => $e->recipients->contains(fn ($r) => $r->email === $u->email && $r->routing_order === $e->current_routing_order && in_array($r->status, ['sent', 'delivered'], true)));

        return Inertia::render('Home', [
            'tasks' => $tasks->map(fn ($e) => Presenter::envelopeRow($e))->values(),
            'activity' => (clone $mine)->with(['recipients', 'sender'])->where('status', '!=', 'created')->latest('updated_at')->limit(5)->get()->map(fn ($e) => Presenter::envelopeRow($e))->values(),
            'overview' => [
                'waiting' => (clone $mine)->where('sender_id', $u->id)->whereIn('status', ['sent', 'delivered'])->count(),
                'expiring' => (clone $mine)->where('sender_id', $u->id)->whereIn('status', ['sent', 'delivered'])->whereNotNull('expires_at')->where('expires_at', '<=', now()->addDays(7))->count(),
                'completed' => (clone $mine)->where('status', 'completed')->where('completed_at', '>=', now()->subMonths(6))->count(),
            ],
        ]);
    }
}
