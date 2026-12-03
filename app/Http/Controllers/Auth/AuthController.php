<?php
// FILE: app/Http/Controllers/Auth/AuthController.php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function showLogin()
    {
        if (Auth::check()) {
            return Auth::user()->isAdmin()
                ? redirect()->route('admin.dashboard')
                : redirect()->route('dashboard');
        }

        return view('auth');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $request->session()->regenerate();

            if (Auth::user()->isAdmin()) {
                return redirect()->route('admin.dashboard');
            }

            return redirect()->intended(route('dashboard'));
        }

        return back()->withErrors([
            'email' => 'The provided credentials do not match our records.',
        ])->onlyInput('email', 'remember');
    }

    public function showRegister()
    {
        if (Auth::check()) {
            return Auth::user()->isAdmin()
                ? redirect()->route('admin.dashboard')
                : redirect()->route('dashboard');
        }

        return view('auth');
    }

    public function register(Request $request)
    {
        $validated = $request->validate([
            'first_name'  => 'required|string|max:255',
            'last_name'   => 'required|string|max:255',
            'email'       => 'required|string|email|max:255|unique:user_credentials,email',
            'password'    => 'required|string|min:8|confirmed',
            'role'        => 'required|in:student,teacher',
            'grade_level' => 'nullable|string|max:50',
            'section'     => 'nullable|string|max:100',
        ]);

        DB::transaction(function () use ($validated) {
            $user = User::create([
                'first_name'  => $validated['first_name'],
                'last_name'   => $validated['last_name'],
                'role'        => $validated['role'],
                'grade_level' => $validated['grade_level'] ?? null,
                'section'     => $validated['section'] ?? null,
            ]);

            $user->credential()->create([
                'email'    => $validated['email'],
                'password' => Hash::make($validated['password']),
            ]);

            $user->progress()->create([
                'total_xp'     => 0,
                'level'        => 1,
                'skill_rating' => 1000.00,
            ]);
        });

        return redirect()->route('login')
            ->with('status', 'Account created successfully! Please log in to continue.');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}