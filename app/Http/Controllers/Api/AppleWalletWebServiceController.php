<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppleDeviceRegistration;
use App\Models\CustomerPass;
use App\Services\Wallet\AppleWalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AppleWalletWebServiceController extends Controller
{
    public function __construct(private AppleWalletService $appleWallet) {}

    /**
     * Register a device to receive push notifications for a pass.
     */
    public function registerDevice(
        Request $request,
        string $deviceLibraryIdentifier,
        string $passTypeIdentifier,
        string $serialNumber
    ): JsonResponse|Response {
        $pass = $this->authorizePass($request, $serialNumber);
        if (! $pass) {
            return response('', 401);
        }

        $pushToken = (string) $request->input('pushToken', '');
        if ($pushToken === '') {
            return response()->json(['error' => 'pushToken is required'], 400);
        }

        $existing = AppleDeviceRegistration::where([
            'device_library_identifier' => $deviceLibraryIdentifier,
            'pass_type_identifier' => $passTypeIdentifier,
            'serial_number' => $serialNumber,
        ])->first();

        if ($existing) {
            $existing->update(['push_token' => $pushToken]);

            return response('', 200);
        }

        AppleDeviceRegistration::create([
            'customer_pass_id' => $pass->id,
            'device_library_identifier' => $deviceLibraryIdentifier,
            'push_token' => $pushToken,
            'pass_type_identifier' => $passTypeIdentifier,
            'serial_number' => $serialNumber,
        ]);

        if (! $pass->apple_registered_at) {
            $pass->update([
                'wallet_platform' => 'apple',
                'apple_registered_at' => now(),
            ]);
        }

        return response('', 201);
    }

    /**
     * Unregister a device from pass notifications.
     */
    public function unregisterDevice(
        Request $request,
        string $deviceLibraryIdentifier,
        string $passTypeIdentifier,
        string $serialNumber
    ): Response {
        $pass = $this->authorizePass($request, $serialNumber);
        if (! $pass) {
            return response('', 401);
        }

        AppleDeviceRegistration::where([
            'device_library_identifier' => $deviceLibraryIdentifier,
            'pass_type_identifier' => $passTypeIdentifier,
            'serial_number' => $serialNumber,
        ])->delete();

        return response('', 200);
    }

    /**
     * Get the serial numbers for passes associated with a device that have been updated.
     */
    public function updatedPasses(
        Request $request,
        string $deviceLibraryIdentifier,
        string $passTypeIdentifier
    ): JsonResponse|Response {
        $since = $request->query('passesUpdatedSince');

        $registrations = AppleDeviceRegistration::with('pass')
            ->where('device_library_identifier', $deviceLibraryIdentifier)
            ->where('pass_type_identifier', $passTypeIdentifier)
            ->get();

        if ($registrations->isEmpty()) {
            return response('', 204);
        }

        $updatedSerials = [];
        $latestTag = 0;
        $sinceTag = is_numeric($since) ? (int) $since : null;

        foreach ($registrations as $reg) {
            $pass = $reg->pass;
            if (! $pass) {
                continue;
            }

            $passTag = is_numeric($pass->last_updated_tag) ? (int) $pass->last_updated_tag : 0;
            if ($sinceTag === null || $passTag > $sinceTag) {
                $updatedSerials[] = $pass->serial_number;
            }
            if ($passTag > $latestTag) {
                $latestTag = $passTag;
            }
        }

        if ($updatedSerials === []) {
            return response('', 204);
        }

        return response()->json([
            'serialNumbers' => array_values(array_unique($updatedSerials)),
            'lastUpdated' => (string) $latestTag,
        ], 200);
    }

    /**
     * Return the latest signed .pkpass archive for a serial number.
     */
    public function latestPass(
        Request $request,
        string $passTypeIdentifier,
        string $serialNumber
    ): Response|BinaryFileResponse {
        $pass = $this->authorizePass($request, $serialNumber);
        if (! $pass) {
            return response('', 401);
        }

        $pass->loadMissing('merchant');
        if ($pass->merchant->resolvedApplePassTypeId() !== $passTypeIdentifier) {
            return response('', 401);
        }

        if (! $pass->merchant->hasAppleProductionCredentials()) {
            return response('Apple Wallet signing is not configured.', 503);
        }

        $lastModifiedTimestamp = $pass->updated_at?->timestamp ?? time();
        $ifModifiedSince = $request->header('If-Modified-Since');
        if (is_string($ifModifiedSince) && strtotime($ifModifiedSince) !== false && strtotime($ifModifiedSince) >= $lastModifiedTimestamp) {
            return response('', 304);
        }

        $pkpassPath = $this->appleWallet->createPkpassFile($pass);

        return response()->download($pkpassPath, "{$pass->serial_number}.pkpass", [
            'Content-Type' => 'application/vnd.apple.pkpass',
            'Last-Modified' => gmdate('D, d M Y H:i:s', $lastModifiedTimestamp).' GMT',
        ]);
    }

    /**
     * Log messages sent by Apple Wallet devices.
     */
    public function logErrors(Request $request): Response
    {
        Log::info('AppleWalletDeviceLog', ['logs' => $request->input('logs', [])]);

        return response('', 200);
    }

    private function authorizePass(Request $request, string $serialNumber): ?CustomerPass
    {
        $header = (string) $request->header('Authorization', '');
        if (! str_starts_with($header, 'ApplePass ')) {
            return null;
        }

        $token = trim(substr($header, 10));
        if ($token === '') {
            return null;
        }

        $pass = CustomerPass::where('serial_number', $serialNumber)->first();
        if (! $pass || ! hash_equals($pass->authentication_token, $token)) {
            return null;
        }

        return $pass;
    }
}
