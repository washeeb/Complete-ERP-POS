<?php

use App\Support\Settings;

/** The Settings page as a short list of groups with a search (owner request 2026-10-24). */
it('lists settings by group with their explanation, and saving one leaves the others alone', function () {
    [$tenant, $owner] = installCompany();
    $this->actingAs(withMfa($owner), 'web');
    app(Settings::class)->set(actorFor($owner), 'receipt.footer', 'Thank you, come again');
    expect(json_encode($this->getJson('/office-api/settings')->assertOk()->json(), JSON_UNESCAPED_UNICODE))->toContain('Tills and cash')->toContain('How the till takes mobile money');
    $this->postJson('/office-api/settings', ['values' => ['momo.confirm' => 'prompt']])->assertOk();
    expect(app(Settings::class)->get('momo.confirm', $tenant->id))->toBe('prompt')
        ->and(app(Settings::class)->get('receipt.footer', $tenant->id))->toBe('Thank you, come again');
});
