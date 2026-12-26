<?php

namespace App\Http\Controllers;

use App\Services\AuditLogFormatter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AuditController extends Controller
{
    public function __construct(private readonly AuditLogFormatter $formatter) {}

    public function index(Request $request): Response
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Akses ditolak. Fitur Audit Trail hanya untuk Administrator Utama.');

        $search = $request->string('search')->trim()->toString();
        $logs = DB::table('inventory_audit_logs')->leftJoin('users', 'inventory_audit_logs.user_id', '=', 'users.id')
            ->select('inventory_audit_logs.*', 'users.name as actor_name');
        if ($search) {
            $logs->where(fn ($q) => $q->where('aksi', 'like', "%$search%")
                ->orWhere('users.name', 'like', "%$search%"));
        }

        return Inertia::render('Audit/Index', [
            'activities' => $logs->orderByDesc('inventory_audit_logs.id')->paginate(15)->withQueryString()
                ->through(fn ($log) => [
                    ...((array) $log),
                    'action' => $this->formatter->action($log->aksi),
                    'action_label' => $this->formatter->action($log->aksi),
                    'subject_label' => $this->formatter->subject($log->subject_type),
                    'subject_type_label' => $this->formatter->subject($log->subject_type),
                    'user' => ['name' => $log->actor_name ?: 'Sistem'],
                    'actor' => ['name' => $log->actor_name ?: 'Sistem'],
                    'description' => $this->formatter->changes($log->perubahan, $log->aksi),
                    'perubahan_ringkasan' => $this->formatter->changes($log->perubahan, $log->aksi),
                    'created_at_human' => $log->created_at ? Carbon::parse($log->created_at)->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i').' WIB' : '—',
                ]),
            'filters' => ['search' => $search],
        ]);
    }
}
