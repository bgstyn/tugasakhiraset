@php
    $selectedRoom = old('room', $asset->room ?? '');
    $selectedLocation = $locations->firstWhere('kode_ruangan', $selectedRoom);
    $legacyRoom = isset($asset) && !$locations->contains('kode_ruangan', $asset->room);
    $selectedFloor = $selectedLocation?->lantai ?? (isset($asset) && $selectedRoom === $asset->room ? $asset->floor : '');
@endphp
<div class="md:col-span-2 lg:col-span-3 grid grid-cols-1 md:grid-cols-4 gap-5">
<div class="ops-field content-start">
    <label for="building" class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-2">Gedung</label>
    <input type="text" id="building" name="building" list="asset-buildings" required value="{{ old('building', $asset->building ?? 'Gedung TI') }}"
        class="w-full" placeholder="Pilih atau ketik gedung">
    <datalist id="asset-buildings">
        @foreach($buildings as $building)
            <option value="{{ $building }}"></option>
        @endforeach
    </datalist>
</div>
<div class="ops-field content-start md:col-span-2">
    <label for="room" class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-2">Ruangan</label>
    <select id="room" name="room" required class="asset-location-select w-full" data-asset-room aria-describedby="room-help">
        <option value="">Pilih ruangan</option>
        @if($legacyRoom)
            <option value="{{ $asset->room }}" data-floor="{{ $asset->floor }}" @selected($selectedRoom === $asset->room)>{{ $asset->room }} - lokasi saat ini</option>
        @endif
        @foreach($locations as $location)
            <option value="{{ $location->kode_ruangan }}" data-floor="{{ $location->lantai }}" @selected($selectedRoom === $location->kode_ruangan)>{{ $location->kode_ruangan }} - {{ $location->nama_ruangan }} (Lantai {{ $location->lantai }})</option>
        @endforeach
    </select>
    <p id="room-help" class="text-xs text-slate-400 mt-2">Pilihan mengikuti <a href="{{ route('locations.index') }}" class="underline">daftar lokasi</a>.</p>
    @if($locations->isEmpty())
        <p class="text-xs text-amber-400 mt-2">Tambahkan lokasi sebelum menempatkan aset baru.</p>
    @endif
</div>
<div class="ops-field content-start">
    <label for="floor" class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-2">Lantai</label>
    <input type="text" id="floor" name="floor" readonly value="{{ $selectedFloor }}" class="w-full" placeholder="Otomatis dari ruangan" aria-describedby="floor-help">
    <p id="floor-help" class="text-xs text-slate-400 mt-2">Terisi otomatis dari lokasi yang dipilih.</p>
</div>
</div>
