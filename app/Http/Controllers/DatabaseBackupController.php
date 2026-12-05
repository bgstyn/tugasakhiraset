<?php

namespace App\Http\Controllers;

use App\Services\DatabaseBackup;
use RuntimeException;

class DatabaseBackupController extends Controller
{
    public function index()
    {
        return view('admin.backups.index');
    }

    public function download(DatabaseBackup $backup)
    {
        try {
            $path = $backup->create();
        } catch (RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return response()->download($path, 'inventaris-ti-'.now()->format('Ymd-His').'.sql.gz', [
            'Content-Type' => 'application/gzip', 'Cache-Control' => 'no-store, private',
        ])->deleteFileAfterSend(true);
    }
}
