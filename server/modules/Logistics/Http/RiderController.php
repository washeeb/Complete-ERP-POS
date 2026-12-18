<?php

namespace Modules\Logistics\Http;

use App\Domain\Licensing\LicenseManager;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\DomainException;
use App\Http\Controllers\Controller;
use App\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Logistics\Domain\RiderPhone;
use Modules\Logistics\Domain\RiderWork;

/** The rider's phone while it has a signal (without one, the same work comes with the phone's queue: RiderParts). */
class RiderController extends Controller
{
    public function __construct(private readonly RiderWork $work, private readonly RiderPhone $phone) {}

    /** The phone, for a person who is still a rider here (the role may have been taken away since the sign-in). */
    private function device(Request $request, bool $writes = true): Device
    {
        $device = $request->attributes->get('device');
        if ($no = $this->phone->refusal($request->user(), $device)) {
            throw new AccessDenied($no);
        }
        $license = $writes ? app(LicenseManager::class)->status() : ['read_only' => false];
        if ($license['read_only']) {
            throw new DomainException($license['message'], 'license_read_only');
        }

        return $device;
    }

    public function day(Request $request): JsonResponse
    {
        return response()->json($this->work->day($this->device($request, false), $request->user()));
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['ok' => true]);
    }

    public function start(Request $request, string $id): JsonResponse
    {
        return $this->done($this->work->start($this->device($request), $request->user(), $id));
    }

    public function deliver(Request $request, string $id): JsonResponse
    {
        $p = $request->validate(['received_by' => ['required', 'string', 'max:120'], 'code' => ['nullable', 'string', 'max:6'], 'photo' => ['nullable', 'string'], 'signature' => ['nullable', 'string'],
            'paid_method' => ['nullable', 'string', 'max:20'], 'paid_reference' => ['nullable', 'string', 'max:80'], 'lat' => ['nullable', 'numeric'], 'lng' => ['nullable', 'numeric']],
            ['received_by.*' => 'Give the name of the person who received it.']);

        return $this->done($this->work->deliver($this->device($request), $request->user(), $id, $p));
    }

    public function fail(Request $request, string $id): JsonResponse
    {
        $p = $request->validate(['reason' => ['required', 'string', 'max:255'], 'lat' => ['nullable', 'numeric'], 'lng' => ['nullable', 'numeric']], ['reason.*' => 'Say why it was not delivered.']);

        return $this->done($this->work->fail($this->device($request), $request->user(), $id, $p));
    }

    public function fuel(Request $request): JsonResponse
    {
        $p = $request->validate(['id' => ['required', 'uuid'], 'vehicle_id' => ['required', 'uuid'], 'litres' => ['required', 'numeric', 'gt:0', 'max:9999'], 'amount_minor' => ['required', 'integer', 'min:1'], 'odometer_km' => ['required', 'integer', 'min:1', 'max:9999999'], 'own_money' => ['boolean']],
            ['vehicle_id.*' => 'Choose the vehicle.', 'litres.*' => 'Enter the litres.', 'amount_minor.*' => 'Enter the amount.', 'odometer_km.*' => 'Enter the kilometres on the clock.']);

        return $this->done($this->work->fuel($this->device($request), $request->user(), $p));
    }

    public function position(Request $request): JsonResponse
    {
        $p = $request->validate(['lat' => ['required', 'numeric', 'between:-90,90'], 'lng' => ['required', 'numeric', 'between:-180,180']]);
        $this->work->seen($this->device($request), $request->user(), (float) $p['lat'], (float) $p['lng']);

        return response()->json(['ok' => true]);
    }

    private function done(string $status): JsonResponse
    {
        return response()->json(['ok' => true, 'status' => $status]);
    }
}
