<?php

namespace App\Domain\Ai\Providers;

use App\Domain\Ai\AiProvider;
use App\Domain\Ai\AiReply;
use App\Domain\Ai\AiUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Any service that speaks the OpenAI chat-completions format: Google Gemini, Groq, OpenRouter, Mistral, OpenAI and
 * others (several have free plans). Cloud: names, phones and e-mails are masked before anything is sent, as for Claude.
 * The cost is not known for free plans, so it is logged as 0 and the monthly budget does not apply. A busy service is
 * asked again (BusyRetry); still busy, a lighter model of the same service answers when one is set (config/ai.php
 * `fallback`), and the usage log names the model that answered. A tool call's `extra_content` (Gemini 3's thought
 * signature) goes back exactly as it came: without it Gemini refuses the next turn ("missing a thought_signature").
 */
final class OpenAiCompatibleProvider implements AiProvider
{
    /**
     * Seconds to wait for one answer. A question's turn normally takes seconds; at busy times a model may hang without
     * answering (seen with Gemini, 2026-12-04), and then the lighter model answers instead. Reading an invoice photo takes longer.
     */
    public const TIMEOUT = 60;

    public const TIMEOUT_IMAGES = 120;

    public function __construct(private readonly string $service, private readonly string $url, private readonly string $key, private string $model,
        private readonly ?string $fallback = null, private readonly bool $retry = true) {}

    public function name(): string
    {
        return $this->service;
    }

    public function model(): string
    {
        return $this->model;
    }

    public function isCloud(): bool
    {
        return true;
    }

    public function costMicroUsd(int $tokensIn, int $tokensOut): int
    {
        return 0;
    }

    public function chat(string $system, array $messages, array $tools = [], array $images = [], bool $json = false): AiReply
    {
        $out = [['role' => 'system', 'content' => $system]];
        foreach ($messages as $m) {
            $out[] = match ($m['role']) {
                'assistant' => array_filter(['role' => 'assistant', 'content' => ($m['content'] ?? '') !== '' ? $m['content'] : null,
                    'tool_calls' => array_map(fn ($c) => ['id' => $c['id'], 'type' => 'function',
                        'function' => ['name' => $c['name'], 'arguments' => json_encode((object) $c['arguments'])]] + (isset($c['extra']) ? ['extra_content' => $c['extra']] : []),
                        $m['tool_calls'] ?? []) ?: null], fn ($v) => $v !== null),
                'tool' => ['role' => 'tool', 'tool_call_id' => $m['tool_call_id'] ?? '', 'content' => (string) $m['content']],
                default => ['role' => 'user', 'content' => $m['content']],
            };
        }
        if ($images) {
            $last = count($out) - 1;
            $out[$last]['content'] = [['type' => 'text', 'text' => (string) $out[$last]['content']],
                ...array_map(fn ($i) => ['type' => 'image_url', 'image_url' => ['url' => "data:{$i['mime']};base64,{$i['data']}"]], $images)];
        }
        $body = ['messages' => $out, 'temperature' => 0.2]
            + ($tools ? ['tools' => array_map(fn ($t) => ['type' => 'function', 'function' => $t], $tools)] : [])
            + ($json ? ['response_format' => ['type' => 'json_object']] : []);
        $label = (string) config("ai.cloud_services.{$this->service}.label", $this->service);
        $post = fn () => Http::timeout($images ? self::TIMEOUT_IMAGES : self::TIMEOUT)->acceptJson()->withToken($this->key)->post(rtrim($this->url, '/').'/chat/completions',
            ['model' => $this->model] + (array) config("ai.cloud_services.{$this->service}.options.{$this->model}", []) + $body);
        $lighter = fn () => $this->retry && $this->fallback && $this->fallback !== $this->model;
        try {
            try {
                $r = BusyRetry::send($post, $this->retry);
            } catch (ConnectionException $e) {
                if (! self::timedOut($e) || ! $lighter()) {
                    throw $e;
                }
                $r = null; // it hung (seen with Gemini at busy times): straight to the lighter model, no waiting
            }
            // Busy, hung, or its limit reached: free plans count requests per model (Gemini's free gemini-3.8-flash allows
            // 20 a day, seen 2026-12-04), so the lighter model can still answer when the chosen one has used its share.
            if ($r === null || ($lighter() && (BusyRetry::busy($r) || $r->status() === 429))) {
                $this->model = $this->fallback; // the rest of this conversation turn stays on it
                $r = BusyRetry::send($post);
            }
        } catch (ConnectionException $e) {
            throw self::timedOut($e)
                ? new AiUnavailable("The {$label} AI service took too long to answer (busy?). Ask again in a minute; the quick questions work without AI.", 'busy')
                : new AiUnavailable("The {$label} AI service could not be reached. Check the server's internet connection.", 'unreachable');
        } catch (Throwable) {
            throw new AiUnavailable("The {$label} AI service could not be reached. Check the server's internet connection.", 'unreachable');
        }
        if ($r->status() === 429) {
            throw new AiUnavailable("The {$label} AI service says the limit is reached for now (free plans allow a number of questions a minute or a day). Try again later.", 'limit');
        }
        if (in_array($r->status(), [401, 403], true)) {
            throw new AiUnavailable("The {$label} AI service refused the API key (.env: AI_CLOUD_API_KEY).", 'key');
        }
        if (BusyRetry::busy($r)) {
            throw new AiUnavailable("The {$label} AI service is busy right now".($this->retry ? ' and stayed busy after trying again' : '').'. Ask again in a minute; the quick questions work without AI.', 'busy');
        }
        if (! $r->successful()) {
            $err = $r->json('error.message') ?? $r->json('0.error.message') ?? $r->body();
            throw new AiUnavailable("The {$label} AI service answered with an error: ".Str::limit((string) $err, 200), 'error');
        }
        $msg = $r->json('choices.0.message') ?? [];
        $calls = array_map(fn ($c) => ['id' => (string) ($c['id'] ?? Str::uuid7()), 'name' => $c['function']['name'] ?? '',
            'arguments' => is_array($c['function']['arguments'] ?? null) ? $c['function']['arguments'] : (json_decode((string) ($c['function']['arguments'] ?? '{}'), true) ?: [])]
            + (isset($c['extra_content']) ? ['extra' => $c['extra_content']] : []),
            $msg['tool_calls'] ?? []);

        return new AiReply((string) ($msg['content'] ?? ''), $calls, (int) $r->json('usage.prompt_tokens', 0), (int) $r->json('usage.completion_tokens', 0));
    }

    /** cURL gave up waiting for the answer (error 28), as opposed to no connection at all. */
    private static function timedOut(ConnectionException $e): bool
    {
        return str_contains($e->getMessage(), 'cURL error 28') || stripos($e->getMessage(), 'timed out') !== false;
    }
}
