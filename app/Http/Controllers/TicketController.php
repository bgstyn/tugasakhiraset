<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\MaintenanceLog;
use App\Models\MaintenanceTicket;
use App\Models\TicketComment;
use App\Models\TicketHistory;
use App\Models\User;
use App\Services\AssetStatusApproval;
use App\Services\MaintenanceAssetStatus;
use App\Services\PublicUploads;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TicketController extends Controller
{
    /**
     * Show report damage form for an asset (public).
     */
    public function createPublic(Asset $asset)
    {
        return view('tickets.create', compact('asset'));
    }

    /**
     * Store reported damage ticket (public).
     */
    public function storePublic(Request $request, Asset $asset, PublicUploads $uploads)
    {
        $validated = $request->validate([
            'reporter_name' => 'required|string|max:150',
            'reporter_contact' => 'nullable|string|max:100',
            'description' => 'required|string',
            'photo' => PublicUploads::IMAGE_RULE,
            'priority' => 'required|in:low,medium,high,critical',
        ], PublicUploads::messages(['photo']));

        $ticket = $uploads->transaction(function (PublicUploads $files) use ($request, $asset, $validated) {
            $photo = $request->hasFile('photo') ? 'storage/'.$files->store($request->file('photo'), 'tickets', 'photo') : null;
            $ticket = MaintenanceTicket::create([
                'asset_id' => $asset->id, 'reporter_name' => $validated['reporter_name'],
                'reporter_contact' => $validated['reporter_contact'] ?? null,
                'description' => $validated['description'], 'photo' => $photo,
                'priority' => $validated['priority'], 'status' => 'open',
            ]);
            TicketHistory::create([
                'ticket_id' => $ticket->id, 'old_status' => null, 'new_status' => 'open',
                'comment' => 'Tiket laporan kerusakan dibuat oleh pelapor.',
            ]);

            return $ticket;
        });

        return redirect()->route('tickets.public.success', $ticket->ticket_number);
    }

    /**
     * Public success page.
     */
    public function successPublic($ticket_number)
    {
        $ticket = MaintenanceTicket::where('ticket_number', $ticket_number)->firstOrFail();

        return view('tickets.success', compact('ticket'));
    }

    /**
     * Show staff tickets dashboard.
     */
    public function index(Request $request)
    {
        $query = MaintenanceTicket::with(['asset', 'assignedTechnician']);

        // Search filter
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('ticket_number', 'like', "%{$search}%")
                    ->orWhere('reporter_name', 'like', "%{$search}%")
                    ->orWhereHas('asset', function ($aq) use ($search) {
                        $aq->where('name', 'like', "%{$search}%")
                            ->orWhere('asset_id', 'like', "%{$search}%");
                    });
            });
        }

        // Status filter
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        // Priority filter
        if ($request->filled('priority')) {
            $query->where('priority', $request->input('priority'));
        }

        $tickets = $query->orderBy('created_at', 'desc')->paginate(10)->withQueryString();

        return view('tickets.index', compact('tickets'));
    }

    /**
     * Display a specific ticket with log history and comments.
     */
    public function show(MaintenanceTicket $ticket)
    {
        $ticket->load(['asset', 'assignedTechnician', 'histories.user', 'comments.user']);
        $technicians = User::where('role', 'teknisi')->get();
        $maintenanceLogs = $ticket->maintenanceLogs()->with(['technician', 'ticket'])->orderByDesc('maintenance_date')->orderByDesc('id')->paginate(10, ['*'], 'maintenance_page');

        return view('tickets.show', compact('ticket', 'technicians', 'maintenanceLogs'));
    }

    /**
     * Technician claims an open ticket (concurrency-safe lock).
     */
    public function claim(MaintenanceTicket $ticket)
    {
        $user = auth()->user();
        if (! $user->isTeknisi() && ! $user->isAdmin()) {
            return back()->with('error', 'Hanya teknisi yang diperbolehkan mengklaim tiket.');
        }

        // Concurrency-safe atomic check
        $updated = DB::table('maintenance_tickets')
            ->where('id', $ticket->id)
            ->whereNull('assigned_to')
            ->where('status', 'open')
            ->update([
                'assigned_to' => $user->id,
                'status' => 'assigned',
                'updated_at' => now(),
            ]);

        if (! $updated) {
            return back()->with('error', 'Gagal klaim: Tiket ini sudah diambil atau ditugaskan ke teknisi lain.');
        }

        // Log history
        TicketHistory::create([
            'ticket_id' => $ticket->id,
            'changed_by' => $user->id,
            'old_status' => 'open',
            'new_status' => 'assigned',
            'comment' => 'Tiket diklaim oleh teknisi '.$user->name.'.',
        ]);

        return back()->with('success', 'Anda berhasil mengambil tugas tiket ini!');
    }

    /**
     * Administrator assigns a ticket to a technician.
     */
    public function assign(Request $request, MaintenanceTicket $ticket)
    {
        if (! auth()->user()->isAdmin()) {
            return back()->with('error', 'Hanya Administrator yang dapat menugaskan tiket.');
        }

        $validated = $request->validate([
            'assigned_to' => 'required|exists:users,id',
        ]);

        $tech = User::findOrFail($validated['assigned_to']);
        if (! $tech->isTeknisi()) {
            return back()->with('error', 'User terpilih bukan merupakan seorang teknisi.');
        }

        $oldStatus = $ticket->status;
        $oldAssigned = $ticket->assigned_to;

        $ticket->assigned_to = $tech->id;
        if ($ticket->status === 'open') {
            $ticket->status = 'assigned';
        }
        $ticket->save();

        // Log history
        TicketHistory::create([
            'ticket_id' => $ticket->id,
            'changed_by' => auth()->id(),
            'old_status' => $oldStatus,
            'new_status' => $ticket->status,
            'comment' => 'Tiket ditugaskan ke teknisi '.$tech->name.' oleh Administrator.',
        ]);

        return back()->with('success', 'Tiket berhasil ditugaskan ke '.$tech->name.'!');
    }

    /**
     * Update the ticket's progress status.
     */
    public function updateStatus(Request $request, MaintenanceTicket $ticket, PublicUploads $uploads, AssetStatusApproval $approvals)
    {
        $user = auth()->user();
        abort_unless($user->isAdmin() || (int) $ticket->assigned_to === (int) $user->id, 403);
        $validated = $request->validate([
            'status' => 'required|in:open,assigned,in_progress,waiting_sparepart,completed,cancelled',
            'comment' => 'nullable|string',
        ]);
        if ($ticket->status === $validated['status']) {
            return back()->with('info', 'Status tiket sudah sesuai. Tidak ada catatan perbaikan tambahan yang dibuat.');
        }
        $logbook = $validated['status'] === 'completed' ? $request->validate([
            'diagnosis' => 'required|string', 'cause' => 'required|string', 'action_taken' => 'required|string',
            'spareparts' => 'nullable|string', 'maintenance_date' => 'required|date',
            'photo_before' => PublicUploads::IMAGE_RULE, 'photo_after' => PublicUploads::IMAGE_RULE,
        ], PublicUploads::messages(['photo_before', 'photo_after'])) : [];
        $statusPending = $uploads->transaction(function (PublicUploads $files) use ($request, $ticket, $user, $validated, $logbook, $approvals) {
            $asset = Asset::query()->lockForUpdate()->findOrFail($ticket->asset_id);
            $ticket = MaintenanceTicket::query()->lockForUpdate()->findOrFail($ticket->id);
            abort_unless($user->isAdmin() || (int) $ticket->assigned_to === (int) $user->id, 403);
            if ($ticket->status === $validated['status']) {
                return false;
            }
            $previous = $ticket->status;
            $pending = false;
            if (in_array($validated['status'], MaintenanceTicket::REPAIR_STATUSES, true)) {
                app(MaintenanceAssetStatus::class)->markUnderRepair($asset);
            }
            if ($validated['status'] === 'completed') {
                $photos = $this->maintenancePhotos($request, $files);
                MaintenanceLog::create([
                    'asset_id' => $asset->id, 'ticket_id' => $ticket->id, 'technician_id' => $user->id,
                    ...Arr::except($logbook, ['photo_before', 'photo_after']),
                    ...$photos, 'notes' => $validated['comment'] ?? null,
                ]);
                $pending = $this->restoreAssetAfterMaintenance($asset, $approvals, $logbook, $ticket->id);
            }
            $ticket->update(['status' => $validated['status']]);
            TicketHistory::create([
                'ticket_id' => $ticket->id, 'changed_by' => $user->id, 'old_status' => $previous,
                'new_status' => $validated['status'], 'comment' => $validated['comment'] ?? ('Status diubah menjadi '.$validated['status'].'.'),
            ]);

            return $pending;
        });

        return redirect()->to(route('tickets.show', $ticket).($validated['status'] === 'completed' ? '#maintenance-notes' : ''))
            ->with('success', $statusPending ? 'Catatan perbaikan tersimpan dan tiket selesai. Perubahan status aset masih menunggu persetujuan.' : 'Status tiket diperbarui. Catatan perbaikan dapat dilihat di bagian Catatan perbaikan.');
    }

    /**
     * Add comment to a ticket.
     */
    public function storeComment(Request $request, MaintenanceTicket $ticket)
    {
        $validated = $request->validate([
            'content' => 'required|string',
        ]);

        TicketComment::create([
            'ticket_id' => $ticket->id,
            'user_id' => auth()->id(),
            'content' => $validated['content'],
        ]);

        return back()->with('success', 'Komentar berhasil ditambahkan.');
    }

    /**
     * Log maintenance manually for an asset (without a ticket).
     */
    public function storeMaintenanceLog(Request $request, Asset $asset, PublicUploads $uploads, AssetStatusApproval $approvals)
    {
        $user = auth()->user();
        abort_unless($user->isTeknisi() || $user->isAdmin(), 403);
        $validated = $request->validate([
            'diagnosis' => 'required|string', 'cause' => 'required|string', 'action_taken' => 'required|string',
            'spareparts' => 'nullable|string', 'notes' => 'nullable|string', 'maintenance_date' => 'required|date',
            'photo_before' => PublicUploads::IMAGE_RULE, 'photo_after' => PublicUploads::IMAGE_RULE,
            'change_status_to_standby' => 'nullable|boolean',
        ], PublicUploads::messages(['photo_before', 'photo_after']));
        $pending = $uploads->transaction(function (PublicUploads $files) use ($request, $asset, $user, $validated, $approvals) {
            $asset = Asset::query()->lockForUpdate()->findOrFail($asset->id);
            MaintenanceLog::create([
                'asset_id' => $asset->id, 'ticket_id' => null, 'technician_id' => $user->id,
                ...Arr::except($validated, ['photo_before', 'photo_after', 'change_status_to_standby']),
                ...$this->maintenancePhotos($request, $files),
            ]);

            return $request->boolean('change_status_to_standby') ? $this->restoreAssetAfterMaintenance($asset, $approvals, $validated) : false;
        });

        return redirect()->to(route('assets.show', $asset).'#maintenance-notes')
            ->with('success', $pending ? 'Catatan perbaikan tersimpan. Perubahan status aset masih menunggu persetujuan.' : 'Catatan perbaikan tersimpan dan dapat dilihat di bagian Catatan perbaikan.');
    }

    private function maintenancePhotos(Request $request, PublicUploads $files): array
    {
        $photos = [];
        foreach (['photo_before', 'photo_after'] as $field) {
            $photos[$field] = $request->hasFile($field) ? 'storage/'.$files->store($request->file($field), 'maintenance', $field) : null;
        }

        return $photos;
    }

    private function restoreAssetAfterMaintenance(Asset $asset, AssetStatusApproval $approvals, array $log, ?int $completedTicket = null): bool
    {
        $repairStatus = app(MaintenanceAssetStatus::class);
        if ($repairStatus->hasActiveRepair($asset, $completedTicket)) {
            $repairStatus->markUnderRepair($asset);
            session()->flash('info', 'Status aset tetap dalam perbaikan karena masih ada tiket yang dikerjakan atau menunggu suku cadang.');

            return false;
        }
        if ($asset->approvals()->where('status', 'pending')->exists() || str_starts_with($asset->status, 'pending_')) {
            return true;
        }
        if ($asset->requiresStatusApproval('standby')) {
            $reason = Str::limit('Hasil perbaikan: '.$log['diagnosis'].'. '.$log['action_taken'], 1000, '');
            $approvals->request($asset, 'standby', $reason);

            return true;
        }
        if ($asset->status !== 'standby') {
            $asset->update(['status' => 'standby']);
        }

        return false;
    }
}
