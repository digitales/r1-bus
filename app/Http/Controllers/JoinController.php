<?php

namespace App\Http\Controllers;

use App\Accounts\People;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * Where an invitation leads: the person picks a password and is signed in.
 */
class JoinController extends Controller
{
    public function create(People $people, string $token): View
    {
        // Looking does not use it up, because chat apps open links to preview them.
        return view('join', ['token' => $token, 'person' => $people->invited($token)]);
    }

    public function store(Request $request, People $people, string $token): RedirectResponse
    {
        // The hash looks at no more than 72 characters.
        $password = $request->validate(['password' => ['required', 'string', 'min:12', 'max:72', 'confirmed']])['password'];

        $id = $people->invited($token) === null ? null : $people->accept($token, Hash::make($password));

        if ($id === null) {
            return redirect()->route('join', ['token' => $token]);
        }

        Auth::login(Auth::getProvider()->retrieveByCredentials(['email' => $people->find($id)['email']]));
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }
}
