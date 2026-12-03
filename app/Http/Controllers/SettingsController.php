<?php

namespace App\Http\Controllers;

use App\Models\CalendarConnection;
use App\Models\TaskStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $isSuperAdmin = $user->isSuperAdmin();

        return view('settings.index', [
            'connection' => CalendarConnection::query()->where('user_id', $user->id)->first(),
            'isSuperAdmin' => $isSuperAdmin,
            'statuses' => $isSuperAdmin
                ? TaskStatus::query()->withCount('assignments')->orderBy('sort_order')->get()
                : collect(),
        ]);
    }
}
