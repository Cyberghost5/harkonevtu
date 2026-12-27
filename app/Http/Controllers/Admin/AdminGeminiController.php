<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GeminiConversation;
use App\Services\GeminiAssistantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AdminGeminiController extends Controller
{
    public function index(Request $request): View
    {
        $userId        = auth()->id();
        $conversations = GeminiConversation::where('user_id', $userId)
            ->orderByDesc('updated_at')
            ->get(['id', 'title', 'model', 'updated_at']);

        $activeConversation = null;
        if ($request->filled('c')) {
            $activeConversation = GeminiConversation::with('messages')
                ->where('user_id', $userId)
                ->find((int) $request->input('c'));
        }

        $models         = GeminiAssistantService::AVAILABLE_MODELS;
        $defaultModel   = GeminiAssistantService::resolveModel();
        $isConfigured   = GeminiAssistantService::resolveApiKey() !== null;
        $isEnabled      = GeminiAssistantService::isEnabled();
        $initialPrompt  = $request->string('q')->toString();

        return view('admin.gemini.index', compact(
            'conversations',
            'activeConversation',
            'models',
            'defaultModel',
            'isConfigured',
            'isEnabled',
            'initialPrompt'
        ));
    }

    public function conversations(): JsonResponse
    {
        $conversations = GeminiConversation::where('user_id', auth()->id())
            ->orderByDesc('updated_at')
            ->limit(30)
            ->get(['id', 'title', 'model', 'updated_at']);

        return response()->json([
            'conversations' => $conversations,
            'is_configured' => GeminiAssistantService::resolveApiKey() !== null,
            'is_enabled'    => GeminiAssistantService::isEnabled(),
            'default_model' => GeminiAssistantService::resolveModel(),
            'models'        => GeminiAssistantService::AVAILABLE_MODELS,
        ]);
    }

    public function show(GeminiConversation $conversation): JsonResponse
    {
        if ($conversation->user_id !== auth()->id()) {
            abort(403);
        }

        $conversation->load('messages');

        return response()->json([
            'conversation' => [
                'id'         => $conversation->id,
                'title'      => $conversation->title,
                'model'      => $conversation->model,
                'updated_at' => optional($conversation->updated_at)->toIso8601String(),
            ],
            'messages' => $conversation->messages->map(fn ($m) => [
                'id'         => $m->id,
                'role'       => $m->role,
                'content'    => $m->content,
                'tools_used' => $m->tools_used ?? [],
                'usage'      => $m->usage,
                'created_at' => optional($m->created_at)->format('M j, g:i A'),
            ])->values(),
        ]);
    }

    public function ask(Request $request, GeminiAssistantService $assistant): JsonResponse
    {
        $validated = $request->validate([
            'prompt'          => ['required', 'string', 'max:6000'],
            'conversation_id' => ['nullable', 'integer', 'exists:gemini_conversations,id'],
            'model'           => ['nullable', 'string', 'max:100'],
        ]);

        $prompt = trim($validated['prompt']);
        $userId = auth()->id();

        if (!empty($validated['conversation_id'])) {
            $conversation = GeminiConversation::findOrFail((int) $validated['conversation_id']);
            if ($conversation->user_id !== $userId) {
                abort(403);
            }
        } else {
            $title = Str::limit(preg_replace('/\s+/', ' ', $prompt) ?: 'New chat', 55);
            $conversation = GeminiConversation::create([
                'user_id' => $userId,
                'title'   => $title,
                'model'   => GeminiAssistantService::resolveModel($validated['model'] ?? null),
            ]);
        }

        try {
            $result = $assistant->ask($conversation, $prompt, $validated['model'] ?? null);
        } catch (\Throwable $e) {
            // Clean up empty newly created conversation if initial request failed before any turn completed
            if ($conversation->messages()->count() === 0) {
                $conversation->delete();
            }

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $userMsg = $conversation->messages()->create([
            'role'    => 'user',
            'content' => $prompt,
        ]);

        $assistantMsg = $conversation->messages()->create([
            'role'           => 'model',
            'content'        => $result['text'],
            'tools_used'     => $result['tools_used'],
            'interaction_id' => $result['interaction_id'],
            'usage'          => $result['usage'],
        ]);

        $conversation->update([
            'model'               => $result['model'],
            'last_interaction_id' => $result['interaction_id'],
        ]);

        return response()->json([
            'success'      => true,
            'conversation' => [
                'id'         => $conversation->id,
                'title'      => $conversation->title,
                'model'      => $conversation->model,
                'updated_at' => optional($conversation->updated_at)->toIso8601String(),
            ],
            'user_message' => [
                'id'         => $userMsg->id,
                'role'       => 'user',
                'content'    => $userMsg->content,
                'created_at' => optional($userMsg->created_at)->format('M j, g:i A'),
            ],
            'assistant_message' => [
                'id'         => $assistantMsg->id,
                'role'       => 'model',
                'content'    => $assistantMsg->content,
                'tools_used' => $assistantMsg->tools_used ?? [],
                'usage'      => $assistantMsg->usage,
                'created_at' => optional($assistantMsg->created_at)->format('M j, g:i A'),
            ],
        ]);
    }

    public function rename(Request $request, GeminiConversation $conversation): JsonResponse
    {
        if ($conversation->user_id !== auth()->id()) {
            abort(403);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
        ]);

        $conversation->update(['title' => trim($validated['title'])]);

        return response()->json([
            'success' => true,
            'title'   => $conversation->title,
        ]);
    }

    public function destroy(GeminiConversation $conversation): JsonResponse
    {
        if ($conversation->user_id !== auth()->id()) {
            abort(403);
        }

        $conversation->delete();

        return response()->json(['success' => true]);
    }
}
