<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl" class="font-bold">Jadwal &amp; Pemesanan Lapangan</flux:heading>
            <flux:subheading>Periksa jam yang sudah terisi maupun tersedia sebelum mengajukan pemesanan.</flux:subheading>
        </div>

        <flux:button :href="route('reservations.history')" variant="outline" size="sm" icon="clipboard-document-list" class="w-full sm:w-auto" wire:navigate>
            Riwayat Saya
        </flux:button>
    </div>

    @php
        $selectedCourtForPrice = $courtId ? \App\Models\Court::query()->find($courtId) : null;
    @endphp
    @if ($selectedCourtForPrice)
        <div class="grid gap-3 sm:grid-cols-2">
            <div class="rounded-xl border border-blue-200 bg-blue-50 p-4 dark:border-blue-900 dark:bg-blue-950/30">
                <div class="text-sm font-semibold text-blue-900 dark:text-blue-200">{{ $selectedCourtForPrice->name }} · Senin–Jumat</div>
                <div class="mt-1 text-lg font-bold text-blue-950 dark:text-blue-100">Rp{{ number_format($selectedCourtForPrice->weekday_price, 0, ',', '.') }} / jam</div>
            </div>
            <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 dark:border-amber-900 dark:bg-amber-950/30">
                <div class="text-sm font-semibold text-amber-900 dark:text-amber-200">{{ $selectedCourtForPrice->name }} · Sabtu–Minggu</div>
                <div class="mt-1 text-lg font-bold text-amber-950 dark:text-amber-100">Rp{{ number_format($selectedCourtForPrice->weekendPrice(), 0, ',', '.') }} / jam</div>
            </div>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-12">
        {{-- Kolom Kiri: Filter Lapangan/Tanggal & Slot Jadwal --}}
        <div class="space-y-5 lg:col-span-7">
            <div class="rounded-xl border border-zinc-200 bg-white p-4 sm:p-5 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:field>
                        <flux:label>Pilih Lapangan</flux:label>
                        <flux:select wire:model.live="courtId">
                            @foreach ($this->courts as $court)
                                <flux:select.option value="{{ $court->id }}">
                                    {{ $court->name }} ({{ $court->is_active ? 'Aktif' : 'Nonaktif' }})
                                </flux:select.option>
                            @endforeach
                        </flux:select>
                    </flux:field>

                    <flux:field>
                        <flux:label>Tanggal Main</flux:label>
                        <flux:input type="date" wire:model.live="bookingDate" />
                    </flux:field>
                </div>

                @if ($this->scheduleData)
                    @php
                        $selectedCourt = $this->scheduleData['court'];
                        $operatingHour = $this->scheduleData['operating_hour'];
                        $activeReservations = $this->scheduleData['reservations'];
                    @endphp

                    <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-zinc-100 pt-4 text-sm dark:border-zinc-800">
                        <span class="font-semibold text-zinc-900 dark:text-white">{{ $selectedCourt->name }}</span>
                        <flux:badge color="indigo" size="sm">{{ $selectedCourt->courtTypeLabel() }}</flux:badge>
                        @if ($selectedCourt->is_active)
                            <flux:badge color="green" size="sm">Aktif</flux:badge>
                        @else
                            <flux:badge color="red" size="sm">Nonaktif</flux:badge>
                        @endif

                        @if ($operatingHour && ! $operatingHour->is_closed)
                            <span class="text-xs text-zinc-500 dark:text-zinc-400">
                                Jam operasional: {{ substr($operatingHour->open_time, 0, 5) }} – {{ substr($operatingHour->close_time, 0, 5) }}
                            </span>
                        @endif
                    </div>

                    @if (! $selectedCourt->is_active)
                        <div class="mt-4">
                            <flux:callout variant="danger" icon="exclamation-triangle" heading="Lapangan Tidak Aktif">
                                <flux:callout.text>Lapangan ini sedang dinonaktifkan oleh admin dan tidak dapat dipesan.</flux:callout.text>
                            </flux:callout>
                        </div>
                    @elseif (! $operatingHour || $operatingHour->is_closed)
                        <div class="mt-4">
                            <flux:callout variant="warning" icon="exclamation-triangle" heading="Lapangan Tutup">
                                <flux:callout.text>Lapangan tidak beroperasi pada tanggal yang dipilih.</flux:callout.text>
                            </flux:callout>
                        </div>
                    @else
                        <div class="mt-5 space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <flux:heading size="sm" class="font-semibold">Ketersediaan Slot Per Jam</flux:heading>
                                <div class="flex items-center gap-2 text-xs">
                                    <flux:badge color="green" size="sm">Tersedia (Klik untuk pilih)</flux:badge>
                                    <flux:badge color="red" size="sm">Terisi</flux:badge>
                                    <flux:badge color="blue" size="sm">Selesai</flux:badge>
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                                @foreach ($this->hourlySlots as $slot)
                                    @if ($slot['available'])
                                        <button
                                            type="button"
                                            wire:click="selectSlot('{{ $slot['start'] }}', '{{ $slot['end'] }}')"
                                            class="flex flex-col items-start rounded-lg border p-2.5 text-left transition {{ $startTime === $slot['start'] && $endTime === $slot['end'] ? 'border-emerald-600 bg-emerald-50 ring-1 ring-emerald-600 dark:border-emerald-400 dark:bg-emerald-950/40' : 'border-emerald-200 bg-emerald-50/50 hover:border-emerald-400 dark:border-emerald-900 dark:bg-emerald-950/20' }}"
                                        >
                                            <span class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $slot['start'] }} – {{ $slot['end'] }}</span>
                                            <span class="text-xs font-medium text-emerald-700 dark:text-emerald-300">Tersedia</span>
                                        </button>
                                    @elseif ($slot['state'] === 'completed')
                                        <div class="flex flex-col items-start rounded-lg border border-blue-200 bg-blue-50/70 p-2.5 opacity-90 dark:border-blue-900/60 dark:bg-blue-950/20">
                                            <span class="text-sm font-semibold text-blue-800 dark:text-blue-200">{{ $slot['start'] }} – {{ $slot['end'] }}</span>
                                            <span class="text-xs font-medium text-blue-700 dark:text-blue-300">Selesai</span>
                                        </div>
                                    @elseif ($slot['state'] === 'booked')
                                        <div class="flex flex-col items-start rounded-lg border border-red-200 bg-red-50/70 p-2.5 opacity-85 dark:border-red-900/60 dark:bg-red-950/20">
                                            <span class="text-sm font-semibold text-red-800 dark:text-red-200">{{ $slot['start'] }} – {{ $slot['end'] }}</span>
                                            <span class="text-xs font-medium text-red-700 dark:text-red-300">Sudah Dibooking</span>
                                        </div>
                                    @else
                                        <div class="flex flex-col items-start rounded-lg border border-zinc-300 bg-zinc-100 p-2.5 opacity-90 dark:border-zinc-700 dark:bg-zinc-800">
                                            <span class="text-sm font-semibold text-zinc-500 dark:text-zinc-400">{{ $slot['start'] }} – {{ $slot['end'] }}</span>
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                        </div>

                        <div class="mt-5 border-t border-zinc-100 pt-4 dark:border-zinc-800">
                            <flux:heading size="sm" class="mb-2 font-semibold">Daftar Jadwal Terisi ({{ $activeReservations->count() }})</flux:heading>
                            @if ($activeReservations->isEmpty())
                                <p class="text-sm text-zinc-500 dark:text-zinc-400">Belum ada pemesanan aktif pada tanggal ini.</p>
                            @else
                                <div class="space-y-2">
                                    @foreach ($activeReservations as $item)
                                        <div class="flex items-center justify-between rounded-lg border border-zinc-200 px-3 py-2 text-sm dark:border-zinc-700">
                                            <span class="font-medium text-zinc-900 dark:text-white">
                                                {{ $item->start_at->format('H:i') }} – {{ $item->end_at->format('H:i') }}
                                            </span>
                                            <flux:badge :color="$item->statusBadgeColor()" size="sm">
                                                {{ $item->statusLabel() }}
                                            </flux:badge>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endif
                @endif
            </div>
        </div>

        {{-- Kolom Kanan: Form Pemesanan --}}
        <div class="lg:col-span-5">
            <div class="rounded-xl border border-zinc-200 bg-white p-4 sm:p-5 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading size="lg" class="font-bold">Form Pemesanan Lapangan</flux:heading>
                <flux:subheading class="mb-4">Isi waktu pemesanan Anda. Sistem akan memvalidasi agar tidak bentrok.</flux:subheading>

                @if ($successMessage)
                    <div class="mb-4">
                        <flux:callout variant="success" icon="check-circle" heading="Pemesanan Tersimpan">
                            <flux:callout.text>{{ $successMessage }}</flux:callout.text>
                        </flux:callout>
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mb-4" data-test="booking-error-callout">
                        <flux:callout variant="danger" icon="exclamation-triangle" heading="Pemesanan Tidak Dapat Diproses">
                            <ul class="list-disc space-y-1 pl-4 text-sm">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </flux:callout>
                    </div>
                @endif

                <form wire:submit="book" class="space-y-4">
                    <flux:field>
                        <flux:label>Lapangan</flux:label>
                        <flux:select wire:model.live="courtId" required>
                            <flux:select.option value="">Pilih lapangan...</flux:select.option>
                            @foreach ($this->courts as $court)
                                <flux:select.option value="{{ $court->id }}">
                                    {{ $court->name }} {{ $court->is_active ? '' : '(Nonaktif)' }}
                                </flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:error name="court_id" />
                    </flux:field>

                    <flux:field>
                        <flux:label>Tanggal Pemesanan</flux:label>
                        <flux:input type="date" wire:model.live="bookingDate" required />
                        <flux:error name="booking_date" />
                    </flux:field>

                    <div class="grid grid-cols-2 gap-3">
                        <flux:field>
                            <flux:label>Jam Mulai</flux:label>
                            <flux:input type="time" wire:model.live="startTime" required />
                            <flux:error name="start_time" />
                        </flux:field>

                        <flux:field>
                            <flux:label>Jam Selesai</flux:label>
                            <flux:input type="time" wire:model.live="endTime" required />
                            <flux:error name="end_time" />
                        </flux:field>
                    </div>

                    @php
                        $estimate = $this->bookingEstimate;
                        $durationHours = intdiv($estimate['duration_minutes'], 60);
                        $durationRemainingMinutes = $estimate['duration_minutes'] % 60;
                    @endphp
                    <div class="rounded-lg border border-zinc-200 bg-zinc-50 p-3 dark:border-zinc-700 dark:bg-zinc-800/60" wire:key="booking-estimate-{{ $bookingDate }}-{{ $startTime }}-{{ $endTime }}">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <div class="text-sm font-semibold text-zinc-900 dark:text-white">Estimasi Harga Sewa</div>
                                @if ($estimate['valid'])
                                    <div class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                        {{ $estimate['day_type'] }} · Rp{{ number_format($estimate['rate'], 0, ',', '.') }} / jam
                                        @if ($estimate['duration_minutes'] > 0)
                                            · {{ $durationHours > 0 ? $durationHours.' jam' : '' }}{{ $durationHours > 0 && $durationRemainingMinutes > 0 ? ' ' : '' }}{{ $durationRemainingMinutes > 0 ? $durationRemainingMinutes.' menit' : '' }}
                                        @endif
                                    </div>
                                @else
                                    <div class="mt-1 text-xs text-red-600 dark:text-red-400">Jam selesai harus setelah jam mulai.</div>
                                @endif
                            </div>
                            @if ($estimate['valid'])
                                <div class="text-right">
                                    <div class="text-lg font-bold text-zinc-900 dark:text-white">Rp{{ number_format($estimate['amount'], 0, ',', '.') }}</div>
                                    <div class="text-xs text-zinc-500 dark:text-zinc-400">estimasi total</div>
                                </div>
                            @endif
                        </div>
                    </div>

                    <flux:field>
                        <flux:label>Jumlah Pemain</flux:label>
                        <flux:input type="number" wire:model="playerCount" min="1" max="8" required />
                        <flux:error name="player_count" />
                    </flux:field>

                    <flux:field>
                        <flux:label>Catatan (Opsional)</flux:label>
                        <flux:textarea wire:model="notes" rows="3" placeholder="Contoh: Pinjam raket atau keterangan tambahan" />
                        <flux:error name="notes" />
                    </flux:field>

                    <flux:button type="submit" variant="primary" class="w-full" icon="check" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="book">Ajukan Pemesanan</span>
                        <span wire:loading wire:target="book">Memproses Pemesanan...</span>
                    </flux:button>
                </form>
            </div>
        </div>
    </div>
</div>
