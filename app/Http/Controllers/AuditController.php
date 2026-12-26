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

        $filters = $this->filters($request);
        $logs = DB::table('inventory_audit_logs')->leftJoin('users', 'inventory_audit_logs.user_id', '=', 'users.id')
            ->select('inventory_audit_logs.*', 'users.name as actor_name')
            ->when($filters['start_date'], fn ($q, $date) => $q->whereDate('inventory_audit_logs.created_at', '>=', $date))
            ->when($filters['end_date'], fn ($q, $date) => $q->whereDate('inventory_audit_logs.created_at', '<=', $date))
            ->when($filters['search'], fn ($q, $search) => $q->where(fn ($q) => $q
                ->whereIn('aksi', $this->formatter->actionsLabelled($search))
                ->orWhere('users.name', 'like', "%$search%")))
            ->orderByDesc('inventory_audit_logs.id')->paginate(15)->withQueryString();
        $names = $this->formatter->names($logs->getCollection());

        return Inertia::render('Audit/Index', [
            'activities' => $logs->through(fn ($log) => [
                'id' => $log->id,
                'waktu' => Carbon::parse($log->created_at)->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i').' WIB',
                'pengguna' => $log->actor_name ?: 'Sistem',
                'aksi' => $this->formatter->action($log->aksi),
                'objek' => $this->formatter->subject($log->subject_type),
                'objek_nama' => $names[$log->subject_type][$log->subject_id] ?? "#{$log->subject_id}",
                'perubahan' => $this->formatter->changes($log->perubahan, $log->aksi, $names),
            ]),
            'filters' => $filters,
        ]);
    }
}
