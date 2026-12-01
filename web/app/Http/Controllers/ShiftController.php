<?php

namespace App\Http\Controllers;

use App\Actions\Shifts\ShiftManager;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ShiftController extends Controller
{
    public function timeIn(Request $request, ShiftManager $shifts): RedirectResponse
    {
        $shifts->timeIn($this->worker($request), $request->user());

        return back();
    }

    public function timeOut(Request $request, ShiftManager $shifts): RedirectResponse
    {
        $shifts->timeOut($this->worker($request), $request->user());

        return back();
    }

    private function worker(Request $request): User
    {
        $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);

        return User::query()->findOrFail($request->integer('user_id'));
    }
}
