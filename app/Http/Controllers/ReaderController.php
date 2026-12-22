<?php

namespace App\Http\Controllers;

use App\School\ScreenBuilder;
use App\School\ScreenImage;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

class ReaderController extends Controller
{
    public function __invoke(ScreenBuilder $screens, ScreenImage $image): JsonResponse
    {
        $screen = $screens->at(CarbonImmutable::now());
        $png = $image->png($screen);

        // In the same answer, because every request costs the reader a second or more of Wi-Fi.
        return response()
            ->json($screen + ['image' => $png === null ? null : base64_encode($png)])
            ->header('Cache-Control', 'no-store, private');
    }
}
