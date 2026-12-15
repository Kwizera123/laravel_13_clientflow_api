<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreWorkspaceRequest;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WorkspaceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $workspaces = $request->user()
            ->workspaces()
            ->withCount('tickets')
            ->latest()
            ->get();

        return response()->json([
            'data' => $workspaces,
        ]);
    }

    public function store(StoreWorkspaceRequest $request): JsonResponse
    {
        $plainApiKey = 'cf_live_' . Str::random(40);
        $baseSlug = Str::slug($request->validated('name'));
        $slug = $baseSlug !== '' ? $baseSlug . '-' . Str::lower(Str::random(5)) : Str::lower(Str::random(10));

        $workspace = DB::transaction(function () use ($request, $plainApiKey, $slug) {
            $workspace = Workspace::create([
                'owner_id' => $request->user()->id,
                'name' => $request->validated('name'),
                'slug' => $slug,
                'api_key_hash' => hash('sha256', $plainApiKey),
            ]);

            $workspace->users()->attach($request->user()->id, [
                'role' => 'owner',
            ]);

            return $workspace;
        });

        return response()->json([
            'message' => 'Workspace created. Save your API key now; it will not be shown again.',
            'data' => $workspace,
            'api_key' => $plainApiKey,
        ], 201);
    }
}