<?php

namespace App\Http\Controllers;

use App\School\ScreenBuilder;
use App\School\ScreenImage;
use App\Support\NearbyDates;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReaderController extends Controller
{
    public function __invoke(Request $request, ScreenBuilder $screens, ScreenImage $image): JsonResponse
    {
        // Without a day it is the live screen, which is all the lock screen asks for.
        $day = $request->validate(['day' => ['nullable', ...NearbyDates::rules()]])['day'] ?? null;
        $screen = $screens->onDay(CarbonImmutable::now(), $day === null ? null : CarbonImmutable::parse($day));
        $png = $image->png($screen);

        // In the same answer, because every request costs the reader a second or more of Wi-Fi.
        return response()
            ->json($screen + ['image' => $png === null ? null : base64_encode($png)])
            ->header('Cache-Control', 'no-store, private');
    }
}
