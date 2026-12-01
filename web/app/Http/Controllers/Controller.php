<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

abstract class Controller
{
    /**
     * Go back and tell the user what their action did. Every action that succeeds must say so.
     */
    protected function backWithSuccess(string $message): RedirectResponse
    {
        $this->flashSuccess($message);

        return back();
    }

    protected function flashSuccess(string $message): void
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
    }
}
