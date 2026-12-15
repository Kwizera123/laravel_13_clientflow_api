<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTicketRequest;
use App\Models\Ticket;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Jobs\TriageTicketJob;

class TicketController extends Controller
{
    public function ingest(StoreTicketRequest $request): JsonResponse
    {
        $providedKey = $request->header('X-Workspace-Key');

        if (! is_string($providedKey) || $providedKey === '') {
            return response()->json([
                'message' => 'Missing X-Workspace-Key header.',
            ], 401);
        }

        $workspace = Workspace::where('api_key_hash', hash('sha256', $providedKey))->first();

        if (! $workspace) {
            return response()->json([
                'message' => 'Invalid workspace API key.',
            ], 401);
        }

        $ticket = Ticket::create([
            'workspace_id' => $workspace->id,
            'customer_email' => $request->validated('customer_email'),
            'subject' => $request->validated('subject'),
            'body' => $request->validated('body'),
            'status' => 'pending',
        ]);

        TriageTicketJob::dispatch($ticket->id);

        return response()->json([
            'message' => 'Ticket received and queued for triage.',
            'data' => $ticket,
        ], 201);

        
    }

    public function index(Request $request, Workspace $workspace): JsonResponse
    {
        $isMember = $workspace->users()
            ->where('users.id', $request->user()->id)
            ->exists();

        if (! $isMember) {
            return response()->json([
                'message' => 'Forbidden.',
            ], 403);
        }

        $tickets = $workspace->tickets()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('urgency'), fn ($q) => $q->where('urgency', $request->string('urgency')))
            ->latest()
            ->paginate(15);

        return response()->json($tickets);
    }

            public function resolve(Request $request, Workspace $workspace, Ticket $ticket): JsonResponse
        {
            $isMember = $workspace->users()
                ->where('users.id', $request->user()->id)
                ->exists();

            if (! $isMember) {
                return response()->json(['message' => 'Forbidden.'], 403);
            }

            if ($ticket->workspace_id !== $workspace->id) {
                return response()->json(['message' => 'Ticket not found in this workspace.'], 404);
            }

            $validated = $request->validate([
                'ai_suggested_reply' => ['nullable', 'string', 'max:10000'],
            ]);

            $ticket->update([
                'status' => 'resolved',
                'ai_suggested_reply' => $validated['ai_suggested_reply'] ?? $ticket->ai_suggested_reply,
            ]);

            return response()->json([
                'message' => 'Ticket marked as resolved.',
                'data' => $ticket->fresh(),
            ]);
        }
}