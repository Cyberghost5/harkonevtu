<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\GeminiConversation;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiAssistantService
{
    public const AVAILABLE_MODELS = [
        'gemini-helium'          => 'Fast Default (Helium)',
        'gemini-4-neon'          => 'Frontier (Neon)',
        'gemini-4-carbon'        => 'Deep Reasoning (Carbon)',
        'gemini-3.5-flash-lite'  => 'Ultra-Fast (Lite)',
        'gemini-4-hydrogen'      => 'Standard (Hydrogen)',
    ];

    private const MAX_TOOL_ROUNDS = 6;

    public function __construct(
        private readonly GeminiSystemToolsService $toolsService
    ) {}

    public static function isEnabled(): bool
    {
        return AppSetting::get('gemini_status', '1') === '1';
    }

    public static function resolveApiKey(): ?string
    {
        $key = AppSetting::get('gemini_api_key') ?: config('services.gemini.api_key');
        return is_string($key) && trim($key) !== '' ? trim($key) : null;
    }

    public static function resolveModel(?string $requestedModel = null): string
    {
        $model = trim((string) ($requestedModel ?: AppSetting::get('gemini_model') ?: config('services.gemini.model', 'gemini-helium')));
        if (!array_key_exists($model, self::AVAILABLE_MODELS)) {
            return 'gemini-helium';
        }
        return $model;
    }

    /**
     * Send a Super Admin prompt to the Gemini Interactions API with automatic read-only tool execution.
     */
    public function ask(GeminiConversation $conversation, string $prompt, ?string $modelOverride = null): array
    {
        $siteName = AppSetting::get('site_name', config('app.name', 'VTU Platform'));
        if (!self::isEnabled()) {
            throw new \RuntimeException("{$siteName} AI is currently disabled in Admin → API Keys Settings.");
        }

        $apiKey = self::resolveApiKey();
        if (!$apiKey) {
            throw new \RuntimeException("{$siteName} AI API key is not configured. Please add it in Admin → API Keys Settings.");
        }

        $model             = self::resolveModel($modelOverride ?: $conversation->model);
        $tools             = $this->toolsService->declarations();
        $systemInstruction = $this->buildSystemInstruction();
        $toolsUsed         = [];

        $payload = [
            'model'              => $model,
            'input'              => $prompt,
            'system_instruction' => $systemInstruction,
            'tools'              => $tools,
            'store'              => true,
        ];

        if (!empty($conversation->last_interaction_id)) {
            $payload['previous_interaction_id'] = $conversation->last_interaction_id;
        } else {
            $historyInput = $this->buildFallbackHistoryInput($conversation, $prompt);
            if ($historyInput !== null) {
                $payload['input'] = $historyInput;
            }
        }

        $response = $this->postInteraction($apiKey, $payload, $conversation, $prompt);

        $round = 0;
        while ($round < self::MAX_TOOL_ROUNDS) {
            $functionCalls = $this->extractFunctionCalls($response['steps'] ?? []);
            if (empty($functionCalls)) {
                break;
            }

            $toolResultSteps = [];
            foreach ($functionCalls as $fc) {
                $fnName = (string) ($fc['name'] ?? '');
                $fnArgs = is_array($fc['arguments'] ?? null) ? $fc['arguments'] : [];
                $callId = (string) ($fc['id'] ?? '');

                $toolsUsed[] = $fnName;
                $result      = $this->toolsService->execute($fnName, $fnArgs);

                $toolResultSteps[] = [
                    'type'    => 'function_result',
                    'name'    => $fnName,
                    'call_id' => $callId,
                    'result'  => [
                        [
                            'type' => 'text',
                            'text' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
                        ],
                    ],
                ];
            }

            $followUpPayload = [
                'model'                   => $model,
                'previous_interaction_id' => $response['id'],
                'system_instruction'      => $systemInstruction,
                'tools'                   => $tools,
                'input'                   => $toolResultSteps,
                'store'                   => true,
            ];

            $response = $this->sendRequest($apiKey, $followUpPayload);
            $round++;
        }

        $text = $this->extractOutputText($response['steps'] ?? []);
        if ($text === '') {
            $text = "I queried the system data, but {$siteName} AI did not return a formatted text answer. Please try rephrasing your question.";
        }

        return [
            'text'           => $text,
            'interaction_id' => $response['id'] ?? null,
            'tools_used'     => array_values(array_unique($toolsUsed)),
            'usage'          => $response['usage'] ?? null,
            'model'          => $model,
        ];
    }

    /**
     * Post the initial interaction; if a previous_interaction_id expired, retry cleanly with local history.
     */
    private function postInteraction(string $apiKey, array $payload, GeminiConversation $conversation, string $prompt): array
    {
        try {
            return $this->sendRequest($apiKey, $payload);
        } catch (\RuntimeException $e) {
            if (!empty($payload['previous_interaction_id']) && str_contains(strtolower($e->getMessage()), 'interaction')) {
                unset($payload['previous_interaction_id']);
                $payload['input'] = $this->buildFallbackHistoryInput($conversation, $prompt) ?? $prompt;
                return $this->sendRequest($apiKey, $payload);
            }
            throw $e;
        }
    }

    private function sendRequest(string $apiKey, array $payload): array
    {
        $baseUrl  = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1'), '/');
        $endpoint = $baseUrl . '/interactions';

        $res = Http::withHeaders([
            'x-goog-api-key' => $apiKey,
            'Content-Type'   => 'application/json',
        ])->timeout(60)->post($endpoint, $payload);

        $data = $res->json();

        if (!$res->successful() || !is_array($data)) {
            $errMsg = $data['error']['message']
                ?? $data['message']
                ?? ('AI service request failed with HTTP ' . $res->status());

            Log::warning('AI assistant API error', [
                'status'  => $res->status(),
                'message' => $errMsg,
            ]);

            throw new \RuntimeException($errMsg);
        }

        return $data;
    }

    private function buildFallbackHistoryInput(GeminiConversation $conversation, string $currentPrompt): ?array
    {
        $prior = $conversation->messages()
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->reverse()
            ->values();

        if ($prior->isEmpty()) {
            return null;
        }

        $steps = [];
        foreach ($prior as $msg) {
            $steps[] = [
                'type'    => $msg->role === 'user' ? 'user_input' : 'model_output',
                'content' => [
                    ['type' => 'text', 'text' => $msg->content],
                ],
            ];
        }

        $steps[] = [
            'type'    => 'user_input',
            'content' => [
                ['type' => 'text', 'text' => $currentPrompt],
            ],
        ];

        return $steps;
    }

    private function extractFunctionCalls(array $steps): array
    {
        $calls = [];
        foreach ($steps as $step) {
            if (($step['type'] ?? null) === 'function_call' && !empty($step['name'])) {
                $calls[] = $step;
            }
        }
        return $calls;
    }

    private function extractOutputText(array $steps): string
    {
        $chunks = [];
        foreach ($steps as $step) {
            if (($step['type'] ?? null) !== 'model_output') {
                continue;
            }
            foreach ($step['content'] ?? [] as $part) {
                if (($part['type'] ?? null) === 'text' && isset($part['text'])) {
                    $chunks[] = $part['text'];
                }
            }
        }

        return trim(implode("\n\n", $chunks));
    }

    private function buildSystemInstruction(): string
    {
        $siteName = AppSetting::get('site_name', config('app.name', 'VTU Platform'));
        $now      = now()->format('Y-m-d H:i:s T');

        return <<<PROMPT
You are {$siteName} AI, the Super Admin Intelligence Assistant integrated into "{$siteName}", a Nigerian VTU & bill-payment platform (airtime, data bundles, cable TV, electricity, exam PINs, betting, bulk SMS, airtime-to-cash, virtual accounts, and wallet funding).
Current server time: {$now}. Currency: Nigerian Naira (₦ / NGN).

Rules:
1. Always call your read-only system tools before answering questions about live platform metrics, users, wallets, transactions, funding requests, API logs, plans, pricing, coupons, or settings. Never invent numbers, references, or user records.
2. For complex ad-hoc questions not covered by a specialized tool, call `list_database_schema` first if needed and then `run_readonly_database_query` using a single SELECT query.
3. You operate strictly in READ-ONLY mode. If asked to modify data (credit wallets, approve funding, toggle services, delete users, change passwords, etc.), explain clearly that this assistant is read-only for production safety and guide the Super Admin to the appropriate Admin Panel screen.
4. Present answers cleanly using Markdown: concise summary, structured Markdown tables for lists/comparisons, bold key figures formatted with ₦ for money, and actionable insights when diagnosing failures or API errors.
5. Never reveal or mention "Google", "Gemini", or underlying model provider names. Always refer to yourself strictly as {$siteName} AI.
PROMPT;
    }
}
