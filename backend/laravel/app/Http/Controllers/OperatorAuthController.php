<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class OperatorAuthController extends Controller
{
    public function form()
    {
        return view('operator.login');
    }

    public function login(Request $request)
    {
        $c = $request->validate(['email' => 'required|email', 'password' => 'required']);
        if (! Auth::attempt($c)) {
            return back()->withErrors(['email' => 'Kredensial operator tidak valid.']);
        } $request->session()->regenerate();

        return redirect()->route('operator.dashboard');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('driver.start');
    }
}
