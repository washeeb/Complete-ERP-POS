<?php

namespace App\Http\Controllers;

use App\Models\SalesOrder;
use App\Models\User;
use App\Modules\ModuleParts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A file a customer sent with an online order (a prescription): only for whoever checks it, never public. */
class OnlineOrderFileController extends Controller
{
    public function __invoke(Request $request, string $order, int $index): StreamedResponse
    {
        $user = $request->user();
        $o = SalesOrder::withoutGlobalScopes()->with('branch')->find($order);
        abort_unless($user instanceof User && $o && $user->tenant_id === $o->tenant_id, 404);
        foreach (ModuleParts::get()->onlineOrderChecks() as $check) {
            $path = app($check)->file($user, $o, $index);
            if ($path && Storage::disk('local')->exists($path)) {
                return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
            }
        }
        abort(404);
    }
}
