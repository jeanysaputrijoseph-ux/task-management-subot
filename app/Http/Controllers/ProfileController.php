<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', ['user' => $request->user()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'username' => ['nullable', 'string', 'max:64', Rule::unique('users', 'username')->ignore($user)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ]);

        $avatar = $data['avatar'] ?? null;
        unset($data['avatar']);
        $previousPhotoPath = $user->profile_photo_path;

        if ($avatar !== null) {
            $photoPath = $avatar->store('profile-photos', 'public');

            if ($photoPath === false) {
                throw new RuntimeException('Foto profil gagal disimpan.');
            }

            $data['profile_photo_path'] = $photoPath;
        }

        DB::transaction(function () use ($data, $user): void {
            $user->update($data);

            $this->recordProfileActivity($user, 'user.profile_updated', 'memperbarui profil sendiri');
        });

        if ($avatar !== null && $previousPhotoPath !== null && ! Storage::disk('public')->delete($previousPhotoPath)) {
            throw new RuntimeException('Foto profil lama gagal dihapus.');
        }

        return redirect()->route('profile.edit')->with('status', 'Profil berhasil diperbarui.');
    }

    public function updatePhoto(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'avatar' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ], [
            'avatar.required' => 'Pilih foto profil terlebih dahulu.',
            'avatar.image' => 'File yang diunggah harus berupa gambar.',
            'avatar.mimes' => 'Foto profil harus berformat JPG atau PNG.',
            'avatar.max' => 'Ukuran foto profil maksimal 2MB.',
            'avatar.uploaded' => 'Foto gagal diunggah. Pastikan ukuran file maksimal 2MB.',
        ]);

        $user = $request->user();
        $photoPath = $data['avatar']->store('profile-photos', 'public');

        if ($photoPath === false) {
            throw new RuntimeException('Foto profil gagal disimpan.');
        }

        $previousPhotoPath = $user->profile_photo_path;

        DB::transaction(function () use ($photoPath, $user): void {
            $user->update(['profile_photo_path' => $photoPath]);

            $this->recordProfileActivity($user, 'user.profile_photo_updated', 'memperbarui foto profil sendiri');
        });

        if ($previousPhotoPath !== null && ! Storage::disk('public')->delete($previousPhotoPath)) {
            throw new RuntimeException('Foto profil lama gagal dihapus.');
        }

        return redirect()->route('profile.edit')->with('status', 'Foto profil berhasil diperbarui.');
    }

    public function destroyPhoto(Request $request): RedirectResponse
    {
        $user = $request->user();
        $photoPath = $user->profile_photo_path;

        if ($photoPath === null) {
            return redirect()->route('profile.edit')->with('status', 'Avatar sudah menggunakan inisial nama.');
        }

        DB::transaction(function () use ($user): void {
            $user->update(['profile_photo_path' => null]);

            $this->recordProfileActivity($user, 'user.profile_photo_removed', 'menghapus foto profil sendiri');
        });

        if (! Storage::disk('public')->delete($photoPath)) {
            throw new RuntimeException('Foto profil gagal dihapus dari penyimpanan.');
        }

        return redirect()->route('profile.edit')->with('status', 'Foto profil dihapus.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'max:12', 'confirmed'],
        ], [
            'current_password.required' => 'Kata sandi lama wajib diisi.',
            'current_password.current_password' => 'Kata sandi lama tidak sesuai.',
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.min' => 'Kata sandi baru minimal 8 karakter.',
            'password.max' => 'Kata sandi baru maksimal 12 karakter.',
        ]);

        $user = $request->user();

        DB::transaction(function () use ($data, $user): void {
            $user->update(['password' => $data['password']]);

            $this->recordProfileActivity($user, 'user.profile_password_updated', 'mengubah kata sandi sendiri');
        });

        return redirect()->route('profile.edit')->with('status', 'Kata sandi berhasil diperbarui.');
    }

    private function recordProfileActivity(User $user, string $action, string $description): void
    {
        ActivityLog::query()->create([
            'user_id' => $user->id,
            'branch_id' => $user->branch_id,
            'actor_role' => $user->role,
            'object_type' => 'user',
            'object_id' => $user->id,
            'action' => $action,
            'description' => $description,
            'result' => 'success',
        ]);
    }
}
