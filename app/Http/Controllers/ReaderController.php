<?php

namespace App\Http\Controllers;

use App\School\SchoolStore;
use App\School\ScreenBuilder;
use App\School\ScreenImage;
use App\Support\NearbyDates;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReaderController extends Controller
{
    public function __invoke(Request $request, ScreenBuilder $screens, ScreenImage $image, SchoolStore $store): JsonResponse
    {
        // Without a day it is the live screen, which is all the lock screen asks for.
        $day = $request->validate(['day' => ['nullable', ...NearbyDates::rules()]])['day'] ?? null;
        $screen = $screens->onDay(CarbonImmutable::now(), $day === null ? null : CarbonImmutable::parse($day));
        // An app from before 1.4.0 would leave old minutes on the screen when it goes
        // offline. It gets no picture of the buses, and draws them in its own size.
        $drawn = $screen['mode'] !== 'buses' || $request->header('X-Reader-Pictures') === 'buses';
        $png = $drawn ? $image->png($screen) : null;

        // There is no scheduler, so the reader's visits keep the promise to delete
        // old emails. A failure here must not cost the reader its screen.
        rescue(fn () => $store->pruneEmails());

        // In the same answer, because every request costs the reader a second or more of Wi-Fi.
        return response()
            ->json($screen + ['image' => $png === null ? null : base64_encode($png)])
            ->header('Cache-Control', 'no-store, private');
    }
}
