@extends('layouts.layout')
@section('title', 'Backup database - Inventaris TI')
@section('page_title', 'Backup database')
@section('content')
<section class="ops-surface max-w-2xl p-6">
    <h1 class="text-lg font-semibold">Backup database</h1>
    <p class="text-sm text-slate-400 mt-2">Unduh salinan data aset, pengguna, tiket, dan riwayat dalam format SQL terkompresi. Foto dan lampiran disimpan terpisah di server dan tidak termasuk dalam file ini.</p>
    <form method="POST" action="{{ route('admin.backups.download') }}" class="mt-5">
        @csrf
        <button type="submit" class="ops-button ops-button-primary" data-backup-download>Unduh backup database</button>
    </form>
    <p class="text-xs text-slate-400 mt-4">Simpan file di tempat pribadi. File unduhan berisi data pengguna dan hanya tersedia untuk administrator.</p>
</section>
@endsection
