<?php

namespace App\Http\Controllers;

use App\Reader\AppPackage;
use App\School\SchoolStore;
use Illuminate\Http\Response;

class ReaderAppController extends Controller
{
    public function __invoke(SchoolStore $store): Response
    {
        $screen = route('reader.screen');

        // The reader sends its token with every request.
        abort_unless(str_starts_with($screen, 'https://'), 403, 'Download the app from the https address of this site.');

        $package = new AppPackage(base_path('reader/app'));

        return response($package->build($screen, $store->readerToken()), headers: [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="howsmycommute.xtapp"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
