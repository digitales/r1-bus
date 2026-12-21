<?php

namespace App\Http\Controllers;

use App\School\ScreenBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

class ReaderController extends Controller
{
    public function __invoke(ScreenBuilder $screens): JsonResponse
    {
        return response()
            ->json($screens->at(CarbonImmutable::now()))
            ->header('Cache-Control', 'no-store, private');
    }
}
