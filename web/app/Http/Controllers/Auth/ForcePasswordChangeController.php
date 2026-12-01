<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Staff\ChangeTemporaryPassword;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class ForcePasswordChangeController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('auth/change-password', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function update(Request $request, ChangeTemporaryPassword $change): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ]);

        $change->handle($request->user(), $validated['password']);

        $this->flashSuccess('Password changed.');

        return redirect()->route('dashboard');
    }
}
