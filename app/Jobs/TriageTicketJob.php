<?php

namespace App\Jobs;

use App\Models\Ticket;
use App\Services\TicketTriageService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class TriageTicketJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [5, 15, 45];
    }

    public function __construct(public readonly int $ticketId) {}

    public function handle(TicketTriageService $triageService): void
    {
        $ticket = Ticket::with('workspace')->find($this->ticketId);

        if (! $ticket || $ticket->status === 'resolved') {
            return;
        }

        $result = $triageService->triage($ticket);

        $ticket->update([
            'category' => $result['category'],
            'urgency' => $result['urgency'],
            'sentiment' => $result['sentiment'],
            'ai_suggested_reply' => $result['ai_suggested_reply'],
            'ai_confidence' => $result['ai_confidence'],
            'status' => 'ai_processed',
            'processed_at' => now(),
        ]);
    }

    public function failed(Throwable $exception): void
    {
        Log::error('TriageTicketJob failed permanently.', [
            'ticket_id' => $this->ticketId,
            'error' => $exception->getMessage(),
        ]);
    }
}