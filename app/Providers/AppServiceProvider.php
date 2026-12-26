<?php

namespace App\Providers;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Inertia\ExceptionResponse;
use Inertia\Inertia;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('manage-inventory', fn (User $user): bool => $user->canManageInventory());

        Inertia::handleExceptionsUsing($this->errorPage(...));
    }

    /**
     * Show errors as a page in the look of the application. Developers keep the debug page for crashes.
     */
    private function errorPage(ExceptionResponse $error): ExceptionResponse|RedirectResponse|null
    {
        $status = $error->statusCode();

        if ($error->request->expectsJson() || ! in_array($status, [403, 404, 419, 429, 500, 503], true)) {
            return null;
        }

        if ($status === 419) {
            return back(303)->with('error', 'Sesi halaman ini sudah habis. Silakan ulangi sekali lagi.');
        }

        if ($status === 500 && config('app.debug')) {
            return null;
        }

        return $error->render('Error', [
            'status' => $status,
            'message' => $status === 403 ? __($error->exception->getMessage()) : null,
        ])->usingMiddleware(HandleInertiaRequests::class);
    }
}
