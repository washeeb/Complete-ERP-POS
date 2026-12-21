<?php

namespace App\Http\Controllers;

use App\Domain\Clock\ClockService;
use App\Domain\Clock\Hikvision;
use App\Domain\Clock\Zkteco;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * What clock-in devices call (paid add-on): ZKTeco and lookalikes at /iclock/… (named by their serial number), Hikvision at
 * its own secret address. Plain text answers, as the devices expect them. An unknown or switched-off device gets 404,
 * so it keeps its scans and sends them again later.
 */
class ClockDeviceController extends Controller
{
    public function zkData(Request $request, Zkteco $zk): Response
    {
        if (! $d = Zkteco::device($request->query('SN'), $request->ip())) {
            return self::text('Unknown device', 404);
        }

        return self::text($request->isMethod('get') ? $zk->handshake($d, $request->query()) : $zk->receive($d, $request->query(), (string) $request->getContent()));
    }

    /** The device asks for commands: none. */
    public function zkCommands(Request $request): Response
    {
        if (! $d = Zkteco::device($request->query('SN'), $request->ip())) {
            return self::text('Unknown device', 404);
        }
        ClockService::seen($d);

        return self::text('OK');
    }

    public function zkCommandDone(Request $request): Response
    {
        return Zkteco::device($request->query('SN'), $request->ip()) ? self::text('OK') : self::text('Unknown device', 404);
    }

    public function hikvision(Request $request, string $token, Hikvision $hik): Response
    {
        if (! $d = Hikvision::device($token, $request->ip())) {
            return self::text('Unknown device', 404);
        }
        $parts = [];
        foreach ($request->allFiles() as $f) {
            foreach (is_array($f) ? $f : [$f] as $file) {
                if ($file->getSize() < 200_000 && str_contains((string) $file->getClientMimeType(), 'json')) {
                    $parts[] = (string) file_get_contents($file->getRealPath()); // the event; a picture part is not kept
                }
            }
        }
        $json = $request->isJson() ? (array) $request->json()->all() : null;
        if (! $json && ! $request->all() && ! $parts && str_starts_with(ltrim((string) $request->getContent()), '{')) {
            $json = json_decode((string) $request->getContent(), true) ?: null; // JSON sent without its content type
        }
        $hik->receive($d, Hikvision::alerts($json, $request->except(array_keys($request->allFiles())), $parts));

        return self::text('OK');
    }

    private static function text(string $body, int $status = 200): Response
    {
        return response($body, $status)->header('Content-Type', 'text/plain');
    }
}
