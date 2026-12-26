<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Read the search text, status and date range that a list or its export is filtered by.
     *
     * @return array{search: string, status: string, start_date: string, end_date: string}
     */
    protected function filters(Request $request): array
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'max:50'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return [
            'search' => trim($data['search'] ?? ''),
            'status' => $data['status'] ?? '',
            'start_date' => $data['start_date'] ?? '',
            'end_date' => $data['end_date'] ?? '',
        ];
    }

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
