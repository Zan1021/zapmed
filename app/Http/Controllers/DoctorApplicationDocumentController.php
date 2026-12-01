<?php

namespace App\Http\Controllers;

use App\Models\DoctorApplication;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * An applicant's HPCSA certificate or ID document. Operations only (the route sits in the admin group).
 * Files live on the private disk. Older applications may still be on the public disk until
 * `php artisan zapmed:secure-doctor-documents` has moved them, so both are checked.
 */
class DoctorApplicationDocumentController extends Controller
{
    public function __invoke(DoctorApplication $application, string $document): StreamedResponse
    {
        $path = match ($document) {
            'certificate' => $application->hpcsa_certificate_path,
            'id' => $application->id_document_path,
            default => null,
        };

        abort_unless($path, 404);

        foreach (['local', 'public'] as $diskName) {
            $disk = Storage::disk($diskName);
            if ($disk->exists($path)) {
                return $disk->response($path, null, ['Cache-Control' => 'private, no-store']);
            }
        }

        abort(404);
    }
}
