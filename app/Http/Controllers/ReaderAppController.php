<?php

namespace App\Http\Controllers;

use App\Reader\AppPackage;
use App\School\SchoolStore;
use Illuminate\Http\Response;

class ReaderAppController extends Controller
{
    public function __invoke(SchoolStore $store): Response
    {
        $package = new AppPackage(base_path('reader/app'));

        return response($package->build(route('reader.screen'), $store->readerToken()), headers: [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="howsmycommute.xtapp"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
