<?php

namespace App\Http\Middleware;

use App\School\SchoolStore;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureReaderToken
{
    public function __construct(private SchoolStore $store) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(hash_equals($this->store->readerToken(), (string) $request->bearerToken()), 401);

        return $next($request);
    }
}
