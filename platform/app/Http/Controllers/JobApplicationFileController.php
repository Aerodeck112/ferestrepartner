<?php

namespace App\Http\Controllers;

use App\Models\JobApplication;
use Illuminate\Support\Facades\Storage;

/** The CV of an application: only for signed-in team members who may read the CRM; never public. */
class JobApplicationFileController extends Controller
{
    public function __invoke(JobApplication $application)
    {
        abort_unless(auth()->user()?->can('view', $application), 403);
        abort_unless($application->cv_path && Storage::disk('private')->exists($application->cv_path), 404);

        return Storage::disk('private')->download($application->cv_path, $application->cv_name ?: basename($application->cv_path), [
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }
}
