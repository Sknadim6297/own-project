<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdminLoginController extends Controller
{
    public function showLoginForm()
    {
        return view('admin.login.login');
    }

    public function store(Request $request)
    {
        $credentials = $request->only('email', 'password');

        if (Auth::guard('admin')->attempt($credentials)) {
            $request->session()->regenerate();

            // Only honour intended URLs inside /admin. A stale customer /login
            // (or other public) intended URL must not hijack the admin session.
            $fallback = route('admin.dashboard');
            $intended = $request->session()->pull('url.intended', $fallback);
            $path = parse_url((string) $intended, PHP_URL_PATH) ?: '';
            if (! is_string($path) || ! str_starts_with($path, '/admin')) {
                $intended = $fallback;
            }

            return redirect()->to($intended)->with('status', 'You are logged in as admin!');
        }

        return redirect()->back()->withInput($request->only('email'))->withErrors([
            'email' => 'The provided credentials do not match our records.',
        ]);
    }

    public function logout()
    {
        Auth::guard('admin')->logout();
        return redirect('/admin/login')->with('status', 'You have been logged out successfully.');
    }
}
