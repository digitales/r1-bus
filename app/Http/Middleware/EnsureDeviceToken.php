<?php

namespace App\Http\Middleware;

use App\Accounts\CurrentHousehold;
use App\Accounts\Households;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureDeviceToken
{
    public function __construct(private Households $households, private CurrentHousehold $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $household = $this->households->withDeviceToken((string) $request->route('token'));
        abort_if($household === null, 404);
        $this->current->use($household);

        return $next($request);
    }
}
