<?php

namespace App\Http\Middleware;

use App\Models\MasterBarang;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user()?->only(['id', 'name', 'email', 'role', 'departemen', 'aktif']),
                'is_super_admin' => (bool) $request->user()?->isSuperAdmin(),
                'can_manage_inventory' => (bool) $request->user()?->canManageInventory(),
            ],
            'attention' => fn () => $request->user()?->aktif ? [
                'low_stock' => MasterBarang::query()->lowStock()->count(),
                'overdue_wo' => WorkOrder::query()->overdue()->count(),
                ...$request->user()->isSuperAdmin()
                    ? ['password_requests' => User::where('aktif', true)->whereNotNull('password_reset_requested_at')->count()]
                    : [],
            ] : null,
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
        ];
    }
}
