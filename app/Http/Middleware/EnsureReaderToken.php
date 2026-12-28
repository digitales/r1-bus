<?php

namespace App\Http\Middleware;

use App\Accounts\CurrentHousehold;
use App\Accounts\Households;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureReaderToken
{
    public function __construct(private Households $households, private CurrentHousehold $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $household = $this->households->withReaderToken((string) $request->bearerToken());
        abort_if($household === null, 401);
        $this->current->use($household);

        return $next($request);
    }
}
