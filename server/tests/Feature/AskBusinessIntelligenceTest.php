<?php

use App\Domain\Ai\AiGateway;
use App\Domain\Ai\AiReply;
use App\Domain\Ai\AiUnavailable;
use App\Domain\Ai\Copilot;
use App\Domain\Ai\CopilotTools;
use App\Domain\Ai\Providers\OpenAiCompatibleProvider;
use App\Support\Progress;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\Support\FakeAiProvider;

// Ask your business as "<product> Business Intelligence" (owner, 2026-12-04, after Gemini answered "Function call is
// missing a thought_signature"): the AI service is not named to staff, the page is told what it is doing, and each answer
// ends with questions to ask next.

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    setUpBranches($this->owner);
    withMfa($this->owner);
    $this->o = actorFor($this->owner);
    AiGateway::fake(null);
    Sleep::fake();
});

afterEach(fn () => AiGateway::fake(null));

it('sends a tool call back with what the service attached to it (Gemini 3 thought signature)', function () {
    $signed = ['google' => ['thought_signature' => 'sig-abc']];
    Http::fakeSequence()
        ->push(['choices' => [['message' => ['role' => 'assistant', 'tool_calls' => [
            ['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'cash_position', 'arguments' => '{}'], 'extra_content' => $signed],
            ['id' => 'call_2', 'type' => 'function', 'function' => ['name' => 'open_alerts', 'arguments' => '{}']],
        ]]]]])
        ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => 'All fine.']]]]);
    $p = new OpenAiCompatibleProvider('gemini', 'https://generativelanguage.googleapis.com/v1beta/openai', 'k', 'gemini-3.8-flash');
    $first = $p->chat('sys', [['role' => 'user', 'content' => 'Cash?']], [['name' => 'cash_position', 'description' => 'd', 'parameters' => ['type' => 'object']]]);
    expect($first->toolCalls[0]['extra'])->toBe($signed)->and($first->toolCalls[1])->not->toHaveKey('extra');

    $p->chat('sys', [['role' => 'user', 'content' => 'Cash?'], ['role' => 'assistant', 'content' => '', 'tool_calls' => $first->toolCalls],
        ['role' => 'tool', 'tool_call_id' => 'call_1', 'content' => '{}'], ['role' => 'tool', 'tool_call_id' => 'call_2', 'content' => '{}']]);
    $calls = Http::recorded()[1][0]['messages'][2]['tool_calls'];
    expect($calls[0]['extra_content'])->toBe($signed)->and($calls[1])->not->toHaveKey('extra_content');
});

it('names the AI as the product, never the service behind it', function () {
    $n = Copilot::name();
    expect($n)->toBe('ZionEX Business Intelligence');
    foreach (['busy', 'limit', 'key', 'unreachable', 'error'] as $reason) {
        $m = Copilot::plain(new AiUnavailable('The Google Gemini AI service is busy right now.', $reason))->getMessage();
        expect($m)->toStartWith($n)->not->toContain('Gemini');
    }
    // The company's own setup (AI off, no key) is said as it is.
    expect(Copilot::plain(new AiUnavailable('AI is switched off.'))->getMessage())->toBe('AI is switched off.');

    // On the page: a busy service is reported under the product's name; the AI usage log keeps the service's words.
    Http::fake(['*' => Http::response(['error' => ['message' => 'high demand']], 503)]);
    AiGateway::fake(new OpenAiCompatibleProvider('gemini', 'https://generativelanguage.googleapis.com/v1beta/openai', 'k', 'gemini-3.8-flash'));
    $this->actingAs($this->owner, 'web');
    $r = $this->postJson('/office-api/ask', ['question' => 'Cash?'])->assertOk()->json();
    expect($r['notice'])->toContain($n)->not->toContain('Gemini');
    expect($this->getJson('/office-api/ask')->json('name'))->toBe($n);
});

it('tells the page what it is doing while it works', function () {
    $labels = [];
    Progress::$onPut = function (array $p) use (&$labels) {
        $labels[] = $p['label'];
    };
    try {
        AiGateway::fake(new FakeAiProvider([
            new AiReply('', [['id' => 't1', 'name' => 'cash_position', 'arguments' => []]]),
            new AiReply("You have money in the bank.\nNext: Cash-flow forecast? | Who owes us?"),
        ], cloud: true));
        app(Copilot::class)->ask($this->o, 'Cash?');
    } finally {
        Progress::$onPut = null;
    }
    $n = Copilot::name();
    expect(array_values(array_unique($labels)))->toBe(["Asking {$n}", "{$n} is reading the money accounts", "{$n} is putting the answer together"])
        ->and(array_keys(Copilot::READING))->toEqualCanonicalizing(array_column(app(CopilotTools::class)->definitions($this->owner), 'name'));
});

it('ends each answer with questions to ask next, shown apart from the answer', function () {
    expect(Copilot::suggestions("Felicia sold most.\nNext: Compare with October | Felicia's best-selling products? | Sales by day"))
        ->toBe(['Felicia sold most.', ['Compare with October', "Felicia's best-selling products?", 'Sales by day']])
        ->and(Copilot::suggestions("Done.\n\n**Next:** \"A?\" | \"B?\""))->toBe(['Done.', ['A?', 'B?']])
        ->and(Copilot::suggestions('Next week looks quiet.'))->toBe(['Next week looks quiet.', []])
        ->and(Copilot::suggestions('No suggestions here.'))->toBe(['No suggestions here.', []]);

    AiGateway::fake(new FakeAiProvider([new AiReply("HQ sold the most.\nNext: And last month? | Which products?")]));
    $this->actingAs($this->owner, 'web');
    $r = $this->postJson('/office-api/ask', ['question' => 'Which branch sold most?'])->assertOk()->json();
    expect($r['content'])->toBe('HQ sold the most.')->and($r['suggestions'])->toBe(['And last month?', 'Which products?']);
});
