<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Return the id of the signed-in user, who must be active.
     */
    protected function userId(Request $request): int
    {
        abort_unless($request->user() && $request->user()->aktif, 403);

        return $request->user()->id;
    }

    /**
     * Determine whether the current request expects an Inertia response (redirect).
     */
    protected function wantsInertia(Request $request): bool
    {
        return $request->header('X-Inertia') === 'true';
    }

    /**
     * Return a redirect for Inertia requests or a JSON response for API callers.
     */
    protected function respond(Request $request, mixed $data, int $status = 200, ?string $flashMessage = null): JsonResponse|RedirectResponse
    {
        if ($this->wantsInertia($request)) {
            $redirect = redirect()->back();
            if ($flashMessage) {
                $redirect->with('success', $flashMessage);
            }

            return $redirect;
        }

        return response()->json($data, $status);
    }
}
