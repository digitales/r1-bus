<?php

namespace App\Http\Controllers;

use App\Accounts\People;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Everyone has their own address to bookmark. It is not a key: it opens only
 * for the person it belongs to, once they have signed in.
 */
class DashboardController extends Controller
{
    public function __construct(private People $people) {}

    public function mine(): RedirectResponse
    {
        return redirect()->route('dashboard.show', ['link' => $this->people->link(Auth::user()->person)]);
    }

    public function show(string $link): View
    {
        // Someone else's link and one that never existed look the same.
        abort_unless(hash_equals($this->people->link(Auth::user()->person), $link), 404);

        return view('dashboard');
    }
}
