<?php

namespace App\Services;

use App\Models\Conversation;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AiService
{
    public function reply(Conversation $conversation): ?string
    {
        $systemPrompt = file_get_contents(resource_path('prompts/shop_assistant.txt'));

        // 2. Last 10 messages as chat history (oldest first)
        $history = $conversation->messages()
            ->latest('id')->take(10)->get()->reverse()
            ->filter(fn ($m) => filled($m->body))
            ->map(fn ($m) => [
                'role'  => $m->direction === 'in' ? 'user' : 'model',
                'parts' => [['text' => $m->body]],
            ])
            ->values()
            ->all();

        // 3. Call Gemini (main model, then fallback model if Google is overloaded)
        $payload = [
            'system_instruction' => ['parts' => [['text' => $systemPrompt]]],
            'contents'           => $history,
        ];

        $models = array_filter(array_unique([
            config('services.gemini.model'),
            config('services.gemini.fallback_model'),
        ]));

        foreach ($models as $model) {
            try {
                $response = $this->callGemini($model, $payload);
            } catch (\Illuminate\Http\Client\ConnectionException $e) {
                // Timeout / network problem: log it and try the next model
                Log::error('Gemini connection error', ['model' => $model, 'error' => $e->getMessage()]);
                continue;
            }

            if ($response->successful()) {
                // 4. Get the reply text
                return $response->json('candidates.0.content.parts.0.text');
            }

            Log::error('Gemini error', ['model' => $model, 'status' => $response->status(), 'body' => $response->body()]);

            // Only fall back to another model when the problem is temporary overload
            if (! $this->isTemporary($response->status())) {
                return null;
            }
        }

        return null;
    }

    private function callGemini(string $model, array $payload): \Illuminate\Http\Client\Response
    {
        // Retry up to 3 times (waits 1s, then 3s) on 429/500/503; don't throw on final failure
        return Http::withHeaders([
                'x-goog-api-key' => config('services.gemini.key'),
            ])
            ->timeout(30)
            ->retry([1000, 3000], when: fn ($e) => $e instanceof \Illuminate\Http\Client\ConnectionException
                || ($e instanceof \Illuminate\Http\Client\RequestException && $this->isTemporary($e->response->status())),
                throw: false)
            ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", $payload);
    }

    private function isTemporary(int $status): bool
    {
        return in_array($status, [429, 500, 503], true);
    }
}