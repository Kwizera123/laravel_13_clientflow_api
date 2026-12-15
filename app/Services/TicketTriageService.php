<?php

namespace App\Services;

use App\Models\Ticket;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class TicketTriageService
{
    /**
     * @return array{
     *     category: string,
     *     urgency: string,
     *     sentiment: string,
     *     ai_suggested_reply: string,
     *     ai_confidence: float
     * }
     */
    public function triage(Ticket $ticket): array
    {
        $apiKey = config('services.gemini.api_key');
        $model = config('services.gemini.model', 'gemini-3.5-flash-lite');

        if (! is_string($apiKey) || $apiKey === '') {
            throw new RuntimeException('GEMINI_API_KEY is not configured.');
        }

        $knowledgeContext = $ticket->workspace
            ->knowledgeItems()
            ->latest()
            ->take(10)
            ->get(['title', 'content'])
            ->map(fn ($item) => "- {$item->title}: {$item->content}")
            ->implode("\n");

        $prompt = <<<PROMPT
You are a customer support triage assistant. Analyze the incoming ticket using the workspace knowledge base below when relevant.

Workspace Knowledge Base:
{$knowledgeContext}

Incoming Ticket:
Customer Email: {$ticket->customer_email}
Subject: {$ticket->subject}
Body: {$ticket->body}

Classify category, urgency, and sentiment, draft a helpful customer reply grounded in the knowledge base, and estimate your confidence between 0.0 and 1.0.
PROMPT;

        $response = Http::timeout(30)
            ->retry(2, 500)
            ->withHeaders([
                'x-goog-api-key' => $apiKey,
                'Content-Type' => 'application/json',
            ])
            ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                'contents' => [
                    [
                        'parts' => [
                            ['text' => $prompt],
                        ],
                    ],
                ],
                'generationConfig' => [
                    'responseMimeType' => 'application/json',
                    'responseSchema' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'category' => [
                                'type' => 'STRING',
                                'enum' => ['billing', 'technical_support', 'sales_lead', 'spam'],
                            ],
                            'urgency' => [
                                'type' => 'STRING',
                                'enum' => ['low', 'medium', 'high', 'critical'],
                            ],
                            'sentiment' => [
                                'type' => 'STRING',
                                'enum' => ['positive', 'neutral', 'frustrated'],
                            ],
                            'ai_suggested_reply' => [
                                'type' => 'STRING',
                            ],
                            'ai_confidence' => [
                                'type' => 'NUMBER',
                            ],
                        ],
                        'required' => [
                            'category',
                            'urgency',
                            'sentiment',
                            'ai_suggested_reply',
                            'ai_confidence',
                        ],
                    ],
                ],
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Gemini API request failed: ' . $response->body());
        }

        $rawText = data_get($response->json(), 'candidates.0.content.parts.0.text');

        if (! is_string($rawText) || $rawText === '') {
            throw new RuntimeException('Gemini API returned empty structured content.');
        }

        $decoded = json_decode($rawText, true);

        if (! is_array($decoded)) {
            throw new RuntimeException('Failed to decode Gemini structured JSON output.');
        }

        $confidence = max(0.0, min(1.0, (float) ($decoded['ai_confidence'] ?? 0.5)));

        return [
            'category' => (string) $decoded['category'],
            'urgency' => (string) $decoded['urgency'],
            'sentiment' => (string) $decoded['sentiment'],
            'ai_suggested_reply' => (string) $decoded['ai_suggested_reply'],
            'ai_confidence' => round($confidence, 3),
        ];
    }
}