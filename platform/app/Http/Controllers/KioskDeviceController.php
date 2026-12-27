<?php

namespace App\Http\Controllers;

use App\Models\KioskCommand;
use App\Models\KioskDevice;
use App\Support\KioskApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** What the Android app on the showroom tablet talks to: the app file, pairing once, then a report every minute. */
class KioskDeviceController extends Controller
{
    public function apk(): BinaryFileResponse
    {
        abort_unless(KioskApp::apk(), 404);

        return response()->file(resource_path(KioskApp::APK), [
            'Content-Type' => 'application/vnd.android.package-archive',
            'Content-Disposition' => 'attachment; filename="ferestre-partner-tableta.apk"',
            'X-Robots-Tag' => 'noindex',
            'Cache-Control' => 'no-cache',
        ]);
    }

    public function pair(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:12'],
            'device' => ['required', 'string', 'max:64'],
        ]);
        if (! KioskApp::usePairCode($data['code'], $request->ip())) {
            return response()->json(['message' => 'Codul nu este bun sau a expirat. Generați unul nou din panou → Tabletă de prezentare.'], 422);
        }
        [$device, $token] = KioskApp::register($request->all());

        return response()->json(['token' => $token, 'name' => $device->name] + KioskApp::pinForTablet());
    }

    public function report(Request $request): JsonResponse
    {
        $device = KioskDevice::findByToken($request->bearerToken());
        if (! $device) {
            return response()->json(['message' => 'Tableta nu mai este asociată.'], 401);
        }
        $device->fill(KioskApp::reported($request->all()));
        $device->last_seen_at = now();
        $device->save();

        $done = array_filter(array_map('intval', (array) $request->input('done', [])));
        if ($done) {
            $device->commands()->whereIn('id', $done)->whereNull('done_at')->update(['done_at' => now()]);
        }
        $commands = $device->commands()->whereNull('done_at')->where('created_at', '>', now()->subDay())
            ->orderBy('id')->get(['id', 'type'])->map(fn (KioskCommand $c) => ['id' => $c->id, 'type' => $c->type])->all();

        $apk = KioskApp::apk();

        return response()->json([
            'name' => $device->name,
            'commands' => $commands,
            'update' => $apk ? ['version_code' => $apk['version_code'], 'url' => '/tableta/aplicatie.apk', 'sha256' => $apk['sha256']] : null,
        ] + KioskApp::pinForTablet());
    }
}
