<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl" class="font-bold">Dashboard Admin</flux:heading>
            <flux:subheading>Ringkasan aktivitas pemesanan dan status lapangan hari ini.</flux:subheading>
        </div>

        <div class="flex flex-col gap-2 sm:flex-row">
            <flux:button :href="route('admin.courts.index')" variant="outline" size="sm" icon="squares-2x2" wire:navigate>
                Kelola Lapangan
            </flux:button>
            <flux:button :href="route('admin.reservations.index')" variant="primary" size="sm" icon="calendar" wire:navigate>
                Kelola Pemesanan
            </flux:button>
        </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <div class="rounded-xl border border-zinc-200 bg-white p-5 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex items-center justify-between">
                <span class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Pemesanan Hari Ini</span>
                <flux:icon name="calendar-days" class="size-5 text-blue-600 dark:text-blue-400" />
            </div>
            <div class="mt-2 text-3xl font-bold text-zinc-900 dark:text-white">
                {{ $this->todayReservationsCount }}
            </div>
            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Tidak termasuk status dibatalkan/kedaluwarsa</p>
        </div>

        <div class="rounded-xl border border-zinc-200 bg-white p-5 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex items-center justify-between">
                <span class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Menunggu Konfirmasi</span>
                <flux:icon name="clock" class="size-5 text-amber-600 dark:text-amber-400" />
            </div>
            <div class="mt-2 text-3xl font-bold text-zinc-900 dark:text-white">
                {{ $this->pendingReservationsCount }}
            </div>
            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Total pemesanan berstatus menunggu</p>
        </div>

        <div class="rounded-xl border border-zinc-200 bg-white p-5 shadow-xs sm:col-span-2 lg:col-span-1 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex items-center justify-between">
                <span class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Lapangan Aktif</span>
                <flux:icon name="building-office" class="size-5 text-emerald-600 dark:text-emerald-400" />
            </div>
            <div class="mt-2 text-3xl font-bold text-zinc-900 dark:text-white">
                {{ $this->activeCourtsCount }} <span class="text-base font-normal text-zinc-500">/ {{ $this->totalCourtsCount }}</span>
            </div>
            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Siap menerima pemesanan pelanggan</p>
        </div>
    </div>

    <div class="rounded-xl border border-zinc-200 bg-white p-4 sm:p-5 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
        <div class="mb-4 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <flux:heading size="lg" class="font-semibold">Jadwal Pemesanan Hari Ini</flux:heading>
            <flux:link :href="route('admin.reservations.index')" class="text-sm" wire:navigate>Lihat semua pemesanan &rarr;</flux:link>
        </div>

        @if ($this->todayReservations->isEmpty())
            <flux:callout variant="secondary" icon="information-circle" heading="Belum ada pemesanan untuk hari ini">
                <flux:callout.text>Pemesanan pelanggan untuk tanggal hari ini akan tampil di sini.</flux:callout.text>
            </flux:callout>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-800/50">
                            <th class="px-4 py-2.5 text-left font-semibold text-zinc-600 dark:text-zinc-300">No. Pemesanan</th>
                            <th class="px-4 py-2.5 text-left font-semibold text-zinc-600 dark:text-zinc-300">Pelanggan</th>
                            <th class="px-4 py-2.5 text-left font-semibold text-zinc-600 dark:text-zinc-300">Lapangan</th>
                            <th class="px-4 py-2.5 text-left font-semibold text-zinc-600 dark:text-zinc-300">Jam</th>
                            <th class="px-4 py-2.5 text-left font-semibold text-zinc-600 dark:text-zinc-300">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($this->todayReservations as $reservation)
                            <tr>
                                <td class="px-4 py-2.5 font-mono text-xs text-zinc-600 dark:text-zinc-300">{{ $reservation->reservation_number }}</td>
                                <td class="px-4 py-2.5 font-medium text-zinc-900 dark:text-white">{{ $reservation->user?->name ?? '-' }}</td>
                                <td class="px-4 py-2.5 text-zinc-600 dark:text-zinc-300">{{ $reservation->court?->name ?? '-' }}</td>
                                <td class="px-4 py-2.5 text-zinc-600 dark:text-zinc-300">{{ $reservation->start_at->format('H:i') }} – {{ $reservation->end_at->format('H:i') }}</td>
                                <td class="px-4 py-2.5">
                                    <flux:badge :color="$reservation->statusBadgeColor()" size="sm">{{ $reservation->statusLabel() }}</flux:badge>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
