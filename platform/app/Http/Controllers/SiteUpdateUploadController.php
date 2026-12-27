<?php

namespace App\Http\Controllers;

use App\Support\SiteUpdate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Receives the update archive in pieces of 1 MB: the hosting accepts only small files in one request (upload_max_filesize),
 * while an update has 10–20 MB. The pieces are appended in order; the last one turns the file into incarcate/{id}.zip.
 */
class SiteUpdateUploadController extends Controller
{
    public const CHUNK = 1024 * 1024;

    public const MAX_CHUNKS = 400;   // 400 MB

    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('updates.manage'), 403);
        $data = $request->validate([
            'id' => ['required', 'regex:/^[a-z0-9]{20,40}$/'],
            'index' => ['required', 'integer', 'min:0', 'max:'.(self::MAX_CHUNKS - 1)],
            'total' => ['required', 'integer', 'min:1', 'max:'.self::MAX_CHUNKS],
            'chunk' => ['required', 'file', 'max:'.(int) (self::CHUNK * 1.1 / 1024)],
        ]);
        $index = (int) $data['index'];   // form fields arrive as text
        $total = (int) $data['total'];
        abort_if($index >= $total, 422);
        $dir = app(SiteUpdate::class)->store('incarcate');
        $part = $dir.'/'.$data['id'].'.part';
        $bytes = (string) file_get_contents($request->file('chunk')->getRealPath());

        if ($index === 0) {
            // a new upload clears what earlier ones left behind (stopped half-way, or uploaded and never installed)
            foreach (glob($dir.'/*.{part,zip}', GLOB_BRACE) ?: [] as $old) {
                if (filemtime($old) < time() - 86400) {
                    @unlink($old);
                }
            }
            if (count(glob($dir.'/*.part') ?: []) >= 3) {
                return response()->json(['ok' => false, 'message' => 'Sunt deja alte încărcări în curs. Încercați din nou peste câteva minute.'], 429);
            }
            file_put_contents($part, '');
        }
        // the pieces come in order and all but the last have exactly 1 MB: the size on disk says which one is due
        clearstatcache(true, $part);
        if (! is_file($part) || filesize($part) !== $index * self::CHUNK
            || ($index < $total - 1 && strlen($bytes) !== self::CHUNK)) {
            return response()->json(['ok' => false, 'message' => 'Bucățile au ajuns în altă ordine. Încărcați arhiva din nou.'], 409);
        }
        file_put_contents($part, $bytes, FILE_APPEND | LOCK_EX);
        if ($index < $total - 1) {
            return response()->json(['ok' => true, 'done' => false]);
        }
        rename($part, $dir.'/'.$data['id'].'.zip');

        return response()->json(['ok' => true, 'done' => true]);
    }
}
