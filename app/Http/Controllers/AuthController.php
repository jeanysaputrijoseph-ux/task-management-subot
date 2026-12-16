<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function create(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);
        $identifier = $credentials['email'];
        $identityColumn = filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $attemptCredentials = [
            $identityColumn => $identifier,
            'password' => $credentials['password'],
            'is_active' => true,
        ];

        if (! Auth::attempt($attemptCredentials)) {
            ActivityLog::query()->create([
                'object_type' => 'authentication',
                'action' => 'auth.login_failed',
                'description' => 'percobaan login gagal',
                'result' => 'failed',
                'metadata' => [
                    'identifier_type' => $identityColumn,
                    'ip_address' => $request->ip(),
                ],
            ]);
            throw ValidationException::withMessages([
                'email' => 'Nama pengguna/email atau kata sandi tidak sesuai.',
            ]);
        }

        $request->session()->regenerate();
        ActivityLog::query()->create([
            'user_id' => Auth::id(),
            'branch_id' => Auth::user()?->branch_id,
            'actor_role' => Auth::user()?->role,
            'object_type' => 'authentication',
            'object_id' => Auth::id(),
            'action' => 'auth.login_success',
            'description' => 'berhasil masuk',
            'result' => 'success',
            'metadata' => ['ip_address' => $request->ip()],
        ]);

        return redirect()->intended(route('dashboard'))
            ->with('show_dashboard_loader', true);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user) {
            ActivityLog::query()->create([
                'user_id' => $user->id,
                'branch_id' => $user->branch_id,
                'actor_role' => $user->role,
                'object_type' => 'authentication',
                'object_id' => $user->id,
                'action' => 'auth.logout',
                'description' => 'keluar dari aplikasi',
                'result' => 'success',
            ]);
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
