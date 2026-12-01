<?php

namespace App\Http\Controllers;

use App\Models\DisplayImage;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * A customer screen picture (promotion slide or mobile money QR code), for the tills of the company. Public on purpose,
 * like the brand images: they are shown to customers; the ?v= fingerprint makes them cacheable for a year.
 */
class DisplayImageController extends Controller
{
    public function __invoke(Request $request, string $slug, string $id): Response
    {
        $tenant = Tenant::where('slug', $slug)->firstOrFail();
        $image = DisplayImage::withoutGlobalScopes()->where('tenant_id', $tenant->id)->whereKey($id)->where('bytes', '>', 0)->firstOrFail();

        return response(base64_decode($image->data), 200, [
            'Content-Type' => $image->mime,
            'Cache-Control' => $request->query('v') ? 'public, max-age=31536000, immutable' : 'public, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cross-Origin-Resource-Policy' => 'cross-origin',
        ]);
    }
}
