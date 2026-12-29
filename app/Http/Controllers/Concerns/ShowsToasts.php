<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

trait ShowsToasts
{
    /**
     * Return to the page the request came from, with a message.
     */
    protected function backWithToast(string $message, string $type = 'success'): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return back();
    }

    protected function backWithPresetToast(int $added, string $singular, string $plural): RedirectResponse
    {
        return $added === 0
            ? $this->backWithToast("Those {$plural} are already in your list.", 'info')
            : $this->backWithToast("{$added} ".($added === 1 ? $singular : $plural).' added.');
    }
}
