<?php

namespace App\Http\Controllers;

use App\Models\LeadFile;
use Illuminate\Support\Facades\Storage;

class LeadFileController extends Controller
{
    public function __invoke(LeadFile $file)
    {
        abort_unless(auth()->user()?->can('crm.view'), 403);
        abort_unless(Storage::disk($file->disk)->exists($file->path), 404);

        return Storage::disk($file->disk)->download($file->path, $file->original_name, [
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }
}
