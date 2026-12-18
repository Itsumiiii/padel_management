<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl" class="font-bold">Daftar Lapangan Padel</flux:heading>
            <flux:subheading>Pilih lapangan aktif untuk melihat jadwal tersedia dan membuat pemesanan.</flux:subheading>
        </div>

        <flux:button :href="route('schedule.index')" variant="primary" size="sm" icon="calendar-days" class="w-full sm:w-auto" wire:navigate>
            Buka Jadwal & Pemesanan
        </flux:button>
    </div>

    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
        <flux:input
            wire:model.live.debounce.300ms="search"
            placeholder="Cari nama, kode, atau lokasi lapangan..."
            icon="magnifying-glass"
            class="w-full sm:max-w-xs"
            clearable
        />

        <flux:select wire:model.live="courtType" class="w-full sm:w-48">
            <flux:select.option value="">Semua Tipe Lapangan</flux:select.option>
            @foreach (\App\Models\Court::courtTypeOptions() as $value => $label)
                <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    @if ($this->courts->isEmpty())
        <flux:callout variant="secondary" icon="information-circle" heading="Belum ada lapangan yang cocok">
            <flux:callout.text>Silakan ubah kata kunci pencarian atau hubungi admin pengelola lapangan.</flux:callout.text>
        </flux:callout>
    @else
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($this->courts as $court)
                @php
                    $todayHours = $court->operatingHours->firstWhere('day_of_week', $this->todayDayOfWeek);
                @endphp

                <div class="flex flex-col justify-between gap-4 rounded-xl border border-zinc-200 bg-white p-5 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ $court->code }}</div>
                                <flux:heading size="lg" class="font-semibold">{{ $court->name }}</flux:heading>
                            </div>

                            @if ($court->is_active)
                                <flux:badge color="green" size="sm">Aktif</flux:badge>
                            @else
                                <flux:badge color="zinc" size="sm">Nonaktif</flux:badge>
                            @endif
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <flux:badge color="indigo" size="sm">{{ $court->courtTypeLabel() }}</flux:badge>
                            @if ($court->location)
                                <flux:badge color="zinc" size="sm" icon="map-pin">{{ $court->location }}</flux:badge>
                            @endif
                        </div>

                        <div class="grid grid-cols-2 gap-2 rounded-lg bg-blue-50 p-3 text-xs dark:bg-blue-950/30">
                            <div>
                                <div class="text-zinc-500 dark:text-zinc-400">Senin–Jumat</div>
                                <div class="font-bold text-zinc-900 dark:text-white">Rp{{ number_format($court->weekday_price, 0, ',', '.') }} / jam</div>
                            </div>
                            <div>
                                <div class="text-zinc-500 dark:text-zinc-400">Sabtu–Minggu</div>
                                <div class="font-bold text-zinc-900 dark:text-white">Rp{{ number_format($court->weekendPrice(), 0, ',', '.') }} / jam</div>
                            </div>
                        </div>

                        <div class="rounded-lg bg-zinc-50 px-3 py-2 text-xs text-zinc-600 dark:bg-zinc-800/60 dark:text-zinc-300">
                            <span class="font-medium">Jam Operasional Hari Ini:</span>
                            @if ($todayHours && ! $todayHours->is_closed)
                                {{ substr($todayHours->open_time, 0, 5) }} – {{ substr($todayHours->close_time, 0, 5) }}
                            @elseif ($todayHours && $todayHours->is_closed)
                                <span class="text-red-600 dark:text-red-400">Tutup</span>
                            @else
                                <span>Belum diatur</span>
                            @endif
                        </div>

                        @if ($court->notes)
                            <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $court->notes }}</p>
                        @endif
                    </div>

                    <div>
                        @if ($court->is_active)
                            <flux:button
                                :href="route('schedule.index', ['court' => $court->id])"
                                variant="primary"
                                size="sm"
                                icon="calendar-days"
                                class="w-full"
                                wire:navigate
                            >
                                Lihat Jadwal & Pesan
                            </flux:button>
                        @else
                            <flux:button variant="outline" size="sm" class="w-full" disabled>
                                Lapangan Sedang Nonaktif
                            </flux:button>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
