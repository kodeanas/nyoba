{{-- Strip penanda untuk admin yang login saat maintenance aktif ($maintenanceNotice dibagikan EnforceMaintenance). --}}
@isset($maintenanceNotice)
    <div role="status" class="relative z-50 flex items-center justify-center gap-2 bg-gold-400 px-4 py-2 text-center text-xs font-bold text-ink-950 sm:text-sm">
        <x-icon name="construction" class="shrink-0" /> {{ $maintenanceNotice }}
    </div>
@endisset
