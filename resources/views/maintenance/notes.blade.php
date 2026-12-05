<section id="maintenance-notes" class="ops-surface maintenance-notes" aria-labelledby="maintenance-notes-heading">
    <header>
        <h2 id="maintenance-notes-heading">Catatan perbaikan</h2>
        <p>Diagnosis, tindakan, dan bukti perbaikan yang telah disimpan.</p>
    </header>
    @forelse($maintenanceLogs as $entry)
        <details class="maintenance-entry">
            <summary>
                <span><strong>{{ $entry->maintenance_date?->format('d/m/Y') ?? 'Tanggal tidak tersedia' }}</strong><small>{{ $entry->technician?->name ?? 'Teknisi tidak tersedia' }}</small></span>
                <span class="maintenance-entry-action">Lihat catatan <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="m5 7 5 5 5-5"/></svg></span>
            </summary>
            <dl class="maintenance-entry-fields">
                @foreach(['diagnosis' => 'Diagnosis', 'cause' => 'Penyebab', 'action_taken' => 'Tindakan perbaikan', 'spareparts' => 'Suku cadang', 'notes' => 'Catatan tambahan'] as $field => $label)
                    <div><dt>{{ $label }}</dt><dd>{{ $entry->$field ?: '-' }}</dd></div>
                @endforeach
            </dl>
            @if($entry->ticket)
                <a class="ops-button ops-button-secondary" href="{{ route('tickets.show', $entry->ticket) }}">Tiket {{ $entry->ticket->ticket_number }}</a>
            @endif
            @if($entry->photo_before || $entry->photo_after)
                <div class="maintenance-entry-photos">
                    @foreach(['photo_before' => 'Foto sebelum perbaikan', 'photo_after' => 'Foto sesudah perbaikan'] as $field => $label)
                        @if($entry->$field)
                            <figure><figcaption>{{ $label }}</figcaption><a href="{{ asset($entry->$field) }}" target="_blank" rel="noopener"><img src="{{ asset($entry->$field) }}" alt="{{ $label }}" loading="lazy"></a></figure>
                        @endif
                    @endforeach
                </div>
            @endif
        </details>
    @empty
        <p class="maintenance-empty">Belum ada catatan perbaikan untuk {{ isset($ticket) ? 'tiket' : 'aset' }} ini.</p>
    @endforelse
    @if($maintenanceLogs->hasPages())
        <div class="maintenance-pagination">{{ $maintenanceLogs->fragment('maintenance-notes')->links() }}</div>
    @endif
</section>
