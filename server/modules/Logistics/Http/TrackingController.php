<?php

namespace Modules\Logistics\Http;

use App\Domain\Branding\Branding;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Http\Response;
use Modules\Logistics\Domain\Tracking;

/** The customer's delivery page, opened from the link in their message. Public: the link itself is the key. */
class TrackingController extends Controller
{
    public function show(string $token): Response
    {
        $job = Tracking::find($token);
        if (! $job) {
            return response()->view('tracking.gone', [], 404);
        }
        app(TenantContext::class)->set($job->tenant_id);
        $tenant = Tenant::findOrFail($job->tenant_id);

        return response()->view('tracking.show', ['t' => Tracking::page($job), 'company' => Branding::nameForBranch($tenant, $job->branch_id), 'brand' => Branding::forTenant($tenant, null, $job->branch_id)])
            ->header('Cache-Control', 'private, no-store');
    }
}
