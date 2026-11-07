<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::in(['branch_admin', 'staff'])],
            'branch_id' => [Rule::requiredIf($request->input('role') === 'branch_admin'), 'nullable', 'integer', 'exists:branches,id'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);
        unset($data['password_confirmation']);
        DB::transaction(function () use ($data, $request): void {
            $user = User::query()->create($data);
            ActivityLog::query()->create([
                'user_id' => $request->user()->id,
                'action' => 'user.created',
                'description' => 'menambahkan pengguna '.$user->name,
            ]);
        });

        return redirect()->route('dashboard')->with('status', 'Pengguna '.$data['name'].' berhasil disimpan.');
    }
}
