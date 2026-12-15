<?php

namespace Tests\Feature;

use App\Jobs\TriageTicketJob;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ClientFlowApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_create_workspace_and_ingest_ticket(): void
    {
        Queue::fake();

        $registerRes = $this->postJson('/api/v1/auth/register', [
            'name' => 'Amina Uwase',
            'email' => 'amina@example.com',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
        ]);

        $registerRes->assertStatus(201);
        $token = $registerRes->json('token');

        $workspaceRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/workspaces', [
                'name' => 'Kigali Support Desk',
            ]);

        $workspaceRes->assertStatus(201);
        $apiKey = $workspaceRes->json('api_key');
        $workspaceId = $workspaceRes->json('data.id');

        $ingestRes = $this->withHeader('X-Workspace-Key', $apiKey)
            ->postJson('/api/v1/tickets', [
                'customer_email' => 'client@example.com',
                'subject' => 'Refund policy question',
                'body' => 'How many days do I have to request a refund?',
            ]);

        $ingestRes->assertStatus(201)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.workspace_id', $workspaceId);

        Queue::assertPushed(TriageTicketJob::class);
    }

    public function test_triage_job_updates_ticket_from_gemini_structured_response(): void
    {
        config(['services.gemini.api_key' => 'test-key']);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode([
                                        'category' => 'billing',
                                        'urgency' => 'medium',
                                        'sentiment' => 'neutral',
                                        'ai_suggested_reply' => 'Refunds are available within 14 days of purchase.',
                                        'ai_confidence' => 0.96,
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $user = User::factory()->create();
        $workspace = Workspace::create([
            'owner_id' => $user->id,
            'name' => 'Billing Desk',
            'slug' => 'billing-desk-test',
            'api_key_hash' => hash('sha256', 'cf_live_test_key'),
        ]);
        $workspace->users()->attach($user->id, ['role' => 'owner']);
        $workspace->knowledgeItems()->create([
            'title' => 'Refund Window',
            'content' => 'Customers can request a full refund within 14 days.',
        ]);

        $ticket = Ticket::create([
            'workspace_id' => $workspace->id,
            'customer_email' => 'buyer@example.com',
            'subject' => 'Need a refund',
            'body' => 'Can I get a refund after 5 days?',
            'status' => 'pending',
        ]);

        (new TriageTicketJob($ticket->id))->handle(app(\App\Services\TicketTriageService::class));

        $ticket->refresh();
        $this->assertSame('ai_processed', $ticket->status);
        $this->assertSame('billing', $ticket->category);
        $this->assertSame('medium', $ticket->urgency);
        $this->assertNotNull($ticket->processed_at);
    }

    public function test_member_can_create_and_list_knowledge_items(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $workspace = Workspace::create([
            'owner_id' => $user->id,
            'name' => 'Docs Workspace',
            'slug' => 'docs-workspace-test',
            'api_key_hash' => hash('sha256', 'cf_live_docs_key'),
        ]);
        $workspace->users()->attach($user->id, ['role' => 'owner']);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/v1/workspaces/{$workspace->id}/knowledge-items", [
                'title' => 'Support Hours',
                'content' => 'We respond Monday to Friday, 08:00 to 18:00 CAT.',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.title', 'Support Hours');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson("/api/v1/workspaces/{$workspace->id}/knowledge-items")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');
    }
}