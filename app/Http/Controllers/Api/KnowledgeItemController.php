<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreKnowledgeItemRequest;
use App\Http\Requests\UpdateKnowledgeItemRequest;
use App\Models\KnowledgeItem;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KnowledgeItemController extends Controller
{
    public function index(Request $request, Workspace $workspace): JsonResponse
    {
        if (! $this->isMember($request, $workspace)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $items = $workspace->knowledgeItems()
            ->latest()
            ->paginate(20);

        return response()->json($items);
    }

    public function store(StoreKnowledgeItemRequest $request, Workspace $workspace): JsonResponse
    {
        if (! $this->isMember($request, $workspace)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $item = $workspace->knowledgeItems()->create($request->validated());

        return response()->json([
            'message' => 'Knowledge item created.',
            'data' => $item,
        ], 201);
    }

    public function update(UpdateKnowledgeItemRequest $request, Workspace $workspace, KnowledgeItem $knowledgeItem): JsonResponse
    {
        if (! $this->isMember($request, $workspace) || $knowledgeItem->workspace_id !== $workspace->id) {
            return response()->json(['message' => 'Not found or forbidden.'], 404);
        }

        $knowledgeItem->update($request->validated());

        return response()->json([
            'message' => 'Knowledge item updated.',
            'data' => $knowledgeItem->fresh(),
        ]);
    }

    public function destroy(Request $request, Workspace $workspace, KnowledgeItem $knowledgeItem): JsonResponse
    {
        if (! $this->isMember($request, $workspace) || $knowledgeItem->workspace_id !== $workspace->id) {
            return response()->json(['message' => 'Not found or forbidden.'], 404);
        }

        $knowledgeItem->delete();

        return response()->json([
            'message' => 'Knowledge item deleted.',
        ]);
    }

    private function isMember(Request $request, Workspace $workspace): bool
    {
        return $workspace->users()
            ->where('users.id', $request->user()->id)
            ->exists();
    }
}