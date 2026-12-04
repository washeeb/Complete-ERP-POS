<?php

use App\Domain\Ai\AiUnavailable;
use App\Domain\Ai\Providers\ClaudeProvider;
use App\Domain\Ai\Providers\OpenAiCompatibleProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

// A busy cloud AI service is asked again, then a lighter model of the same service answers (owner, 2026-12-04, after
// Gemini answered "This model is currently experiencing high demand").

beforeEach(fn () => Sleep::fake());

$gemini = fn (?string $fallback = 'gemini-3.5-flash-lite') => new OpenAiCompatibleProvider('gemini', 'https://generativelanguage.googleapis.com/v1beta/openai', 'k', 'gemini-3.8-flash', $fallback);
$answer = fn (string $text) => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => $text]]], 'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 1]]);
$busy = fn () => Http::response(['error' => ['message' => 'This model is currently experiencing high demand.']], 503);

it('asks a busy service again after 2 and 5 seconds, and answers when it is back', function () use ($gemini, $answer, $busy) {
    Http::fakeSequence()->pushResponse($busy())->pushResponse($busy())->pushResponse($answer('ok'));
    $p = $gemini();
    expect($p->chat('sys', [['role' => 'user', 'content' => 'hi']])->text)->toBe('ok')->and($p->model())->toBe('gemini-3.8-flash');
    Http::assertSentCount(3);
    Sleep::assertSequence([Sleep::for(2000)->milliseconds(), Sleep::for(5000)->milliseconds()]);
});

it('lets the lighter model answer when the chosen one stays busy, and names it for the usage log', function () use ($gemini, $answer, $busy) {
    Http::fakeSequence()->pushResponse($busy())->pushResponse($busy())->pushResponse($busy())->pushResponse($answer('from lite'));
    $p = $gemini();
    expect($p->chat('sys', [['role' => 'user', 'content' => 'hi']])->text)->toBe('from lite')->and($p->model())->toBe('gemini-3.5-flash-lite');
    $models = collect(Http::recorded())->map(fn ($x) => $x[0]['model'])->all();
    expect($models)->toBe(['gemini-3.8-flash', 'gemini-3.8-flash', 'gemini-3.8-flash', 'gemini-3.5-flash-lite']);
});

it('says plainly when the service stays busy', function () use ($gemini, $busy) {
    Http::fake(['*' => $busy()]);
    expect(fn () => $gemini(null)->chat('sys', [['role' => 'user', 'content' => 'hi']]))->toThrow(AiUnavailable::class, 'Google Gemini AI service is busy right now');
    Http::assertSentCount(3);
});

it('never waits after a limit: the lighter model is asked once, as free plans count each model apart', function () use ($gemini) {
    Http::fake(['*' => Http::response(['error' => ['message' => 'quota']], 429)]);
    expect(fn () => $gemini()->chat('sys', [['role' => 'user', 'content' => 'hi']]))->toThrow(AiUnavailable::class, 'limit is reached');
    expect(collect(Http::recorded())->map(fn ($x) => $x[0]['model'])->all())->toBe(['gemini-3.8-flash', 'gemini-3.5-flash-lite']);
    Sleep::assertNeverSlept();
});

it('asks nothing more after a limit when there is no lighter model', function () use ($gemini) {
    Http::fake(['*' => Http::response(['error' => ['message' => 'quota']], 429)]);
    expect(fn () => $gemini(null)->chat('sys', [['role' => 'user', 'content' => 'hi']]))->toThrow(AiUnavailable::class, 'limit is reached');
    Http::assertSentCount(1);
});

it('lets the lighter model answer when the chosen one has used its daily share', function () use ($gemini, $answer) {
    Http::fakeSequence()->push(['error' => ['message' => 'Quota exceeded for metric: generate_content_free_tier_requests, limit: 20, model: gemini-3.8-flash']], 429)
        ->pushResponse($answer('from lite'));
    $p = $gemini();
    expect($p->chat('sys', [['role' => 'user', 'content' => 'hi']])->text)->toBe('from lite')->and($p->model())->toBe('gemini-3.5-flash-lite');
});

it('waits as long as the service asks, up to 10 seconds', function () use ($gemini, $answer) {
    Http::fakeSequence()->push(['error' => ['message' => 'busy']], 503, ['Retry-After' => '1'])->pushResponse($answer('ok'));
    expect($gemini()->chat('sys', [['role' => 'user', 'content' => 'hi']])->text)->toBe('ok');
    Sleep::assertSequence([Sleep::for(1000)->milliseconds()]);
});

it('asks Claude again when it is overloaded', function () {
    Http::fakeSequence()->push(['error' => ['message' => 'Overloaded']], 529)
        ->push(['content' => [['type' => 'text', 'text' => 'ok']], 'usage' => ['input_tokens' => 1, 'output_tokens' => 1]]);
    expect((new ClaudeProvider('k', 'claude-sonnet-5-5'))->chat('sys', [['role' => 'user', 'content' => 'hi']])->text)->toBe('ok');
    Http::assertSentCount(2);
});

it('asks once when "Ask a busy AI service again" is off', function () use ($busy) {
    Http::fake(['*' => $busy()]);
    $p = new OpenAiCompatibleProvider('gemini', 'https://generativelanguage.googleapis.com/v1beta/openai', 'k', 'gemini-3.8-flash', 'gemini-3.5-flash-lite', retry: false);
    expect(fn () => $p->chat('sys', [['role' => 'user', 'content' => 'hi']]))->toThrow(AiUnavailable::class, 'busy right now. Ask again');
    Http::assertSentCount(1);
    Sleep::assertNeverSlept();
});

it('sends what a model needs with it, and only to that model', function () use ($answer) {
    Http::fake(['*' => $answer('ok')]);
    (new OpenAiCompatibleProvider('openai', 'https://api.openai.com/v1', 'k', 'gpt-6-luna'))->chat('sys', [['role' => 'user', 'content' => 'hi']]);
    (new OpenAiCompatibleProvider('openai', 'https://api.openai.com/v1', 'k', 'gpt-4o-mini'))->chat('sys', [['role' => 'user', 'content' => 'hi']]);
    $sent = collect(Http::recorded())->map(fn ($x) => [$x[0]['model'], $x[0]['reasoning_effort'] ?? null])->all();
    expect($sent)->toBe([['gpt-6-luna', 'none'], ['gpt-4o-mini', null]]);
});

it('gives every listed service a text model, a picture model and the address, and a lighter model takes the same kind of work', function () {
    foreach (config('ai.cloud_services') as $id => $s) {
        expect($s['label'] ?? '')->not->toBe('', $id)->and($s['url'])->toStartWith('https://')->and($s['model'])->not->toBe('')->and($s['vision'])->not->toBe('');
        expect(($s['fallback'] ?? null) !== $s['model'] && ($s['vision_fallback'] ?? null) !== $s['vision'])->toBeTrue($id);
    }
});

it('lets the lighter model answer when the chosen one hangs, without waiting', function () use ($gemini, $answer) {
    Http::fakeSequence()->pushFailedConnection('cURL error 28: Operation timed out after 60001 milliseconds')->pushResponse($answer('from lite'));
    $p = $gemini();
    expect($p->chat('sys', [['role' => 'user', 'content' => 'hi']])->text)->toBe('from lite')->and($p->model())->toBe('gemini-3.5-flash-lite');
    Sleep::assertNeverSlept();
});

it('says it took too long, not "no internet", when every model hangs', function () use ($gemini) {
    Http::fake(['*' => Http::failedConnection('cURL error 28: Operation timed out after 60001 milliseconds')]);
    expect(fn () => $gemini()->chat('sys', [['role' => 'user', 'content' => 'hi']]))->toThrow(AiUnavailable::class, 'took too long to answer');
    expect(fn () => $gemini(null)->chat('sys', [['role' => 'user', 'content' => 'hi']]))->toThrow(AiUnavailable::class, 'took too long to answer');
});

it('says "could not be reached" when there is no connection at all', function () use ($gemini) {
    Http::fake(['*' => Http::failedConnection()]);
    expect(fn () => $gemini()->chat('sys', [['role' => 'user', 'content' => 'hi']]))->toThrow(AiUnavailable::class, 'could not be reached');
});
