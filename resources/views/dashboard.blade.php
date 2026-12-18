<x-layouts::app :title="__('Beranda')">
    @if (auth()->user()->isAdmin())
        <livewire:admin.admin-dashboard />
    @else
        @php
            $user = auth()->user();
            $upcomingCount = $user->reservations()
                ->blockingSchedule()
                ->whereDate('booking_date', '>=', now()->toDateString())
                ->count();
            $activeCourtCount = \App\Models\Court::active()->count();
            $recentReservations = $user->reservations()
                ->with('court')
                ->orderByDesc('booking_date')
                ->orderByDesc('start_at')
                ->limit(5)
                ->get();
        @endphp

        <div class="flex flex-col gap-6">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <flux:heading size="xl" class="font-bold">Selamat Datang, {{ $user->name }}</flux:heading>
                    <flux:subheading>Kelola pemesanan lapangan padel Anda dengan mudah dan cepat.</flux:subheading>
                </div>

                <flux:button :href="route('schedule.index')" variant="primary" size="sm" icon="calendar-days" class="w-full sm:w-auto" wire:navigate>
                    Pesan Lapangan
                </flux:button>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="rounded-xl border border-zinc-200 bg-white p-5 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Pemesanan Aktif Mendatang</div>
                    <div class="mt-2 text-3xl font-bold text-zinc-900 dark:text-white">{{ $upcomingCount }}</div>
                    <div class="mt-2">
                        <flux:link :href="route('reservations.history')" class="text-sm" wire:navigate>Lihat riwayat pemesanan &rarr;</flux:link>
                    </div>
                </div>

                <div class="rounded-xl border border-zinc-200 bg-white p-5 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Lapangan Tersedia</div>
                    <div class="mt-2 text-3xl font-bold text-zinc-900 dark:text-white">{{ $activeCourtCount }}</div>
                    <div class="mt-2">
                        <flux:link :href="route('courts.index')" class="text-sm" wire:navigate>Lihat daftar lapangan &rarr;</flux:link>
                    </div>
                </div>
            </div>

            <div class="rounded-xl border border-zinc-200 bg-white p-4 sm:p-5 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                <div class="mb-4 flex items-center justify-between">
                    <flux:heading size="lg" class="font-semibold">Pemesanan Terbaru Anda</flux:heading>
                    <flux:link :href="route('reservations.history')" class="text-sm" wire:navigate>Semua riwayat</flux:link>
                </div>

                @if ($recentReservations->isEmpty())
                    <flux:callout variant="secondary" icon="information-circle" heading="Belum ada pemesanan">
                        <flux:callout.text>Silakan buka menu Jadwal &amp; Pemesanan untuk memesan lapangan.</flux:callout.text>
                    </flux:callout>
                @else
                    <div class="space-y-2">
                        @foreach ($recentReservations as $reservation)
                            <div class="flex flex-col gap-2 rounded-lg border border-zinc-200 p-3 sm:flex-row sm:items-center sm:justify-between dark:border-zinc-700">
                                <div>
                                    <div class="font-medium text-zinc-900 dark:text-white">{{ $reservation->court?->name ?? '-' }}</div>
                                    <div class="text-xs text-zinc-500 dark:text-zinc-400">
                                        {{ $reservation->booking_date->locale('id')->translatedFormat('d M Y') }} &bull;
                                        {{ $reservation->start_at->format('H:i') }} – {{ $reservation->end_at->format('H:i') }} &bull;
                                        {{ $reservation->reservation_number }}
                                    </div>
                                </div>
                                <flux:badge :color="$reservation->statusBadgeColor()" size="sm">
                                    {{ $reservation->statusLabel() }}
                                </flux:badge>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    @endif
</x-layouts::app>
