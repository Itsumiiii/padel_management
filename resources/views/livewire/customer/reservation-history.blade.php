<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl" class="font-bold">Riwayat Pemesanan Saya</flux:heading>
            <flux:subheading>Pantau status pemesanan lapangan Anda dan batalkan jika berhalangan hadir.</flux:subheading>
        </div>

        <flux:button :href="route('schedule.index')" variant="primary" size="sm" icon="plus" class="w-full sm:w-auto" wire:navigate>
            Pesan Lapangan Baru
        </flux:button>
    </div>

    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <flux:select wire:model.live="statusFilter" class="w-full sm:w-56">
            <flux:select.option value="">Semua Status</flux:select.option>
            <flux:select.option value="pending">Menunggu</flux:select.option>
            <flux:select.option value="confirmed">Dikonfirmasi</flux:select.option>
            <flux:select.option value="completed">Selesai</flux:select.option>
            <flux:select.option value="cancelled">Dibatalkan</flux:select.option>
            <flux:select.option value="cancellation_requested">Pengajuan Pembatalan</flux:select.option>
            <flux:select.option value="reschedule_requested">Pengajuan Ubah Jadwal</flux:select.option>
            <flux:select.option value="paid">Lunas</flux:select.option>
            <flux:select.option value="refund_completed">Refund Selesai</flux:select.option>
        </flux:select>
    </div>

    @if ($this->reservations->isEmpty())
        <flux:callout variant="secondary" icon="information-circle" heading="Belum ada riwayat pemesanan">
            <flux:callout.text>Anda belum memiliki pemesanan pada filter ini. Silakan buat pemesanan melalui menu Jadwal & Pemesanan.</flux:callout.text>
        </flux:callout>
    @else
        {{-- Tampilan Kartu untuk Layar Ponsel (<= 768px) --}}
        <div class="grid gap-3 md:hidden">
            @foreach ($this->reservations as $reservation)
                <div class="rounded-xl border border-zinc-200 bg-white p-4 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="text-xs font-mono text-zinc-500 dark:text-zinc-400">{{ $reservation->reservation_number }}</div>
                            <div class="font-semibold text-zinc-900 dark:text-white">{{ $reservation->court?->name ?? '-' }}</div>
                        </div>
                        @if ($reservation->status !== 'reschedule_requested' && $reservation->reschedule_additional_amount && ! $reservation->reschedule_additional_paid)
                            <flux:badge color="amber" size="sm" title="Reschedule disetujui — pembayaran tambahan Rp{{ number_format($reservation->reschedule_additional_amount, 0, ',', '.') }}">Pembayaran Tambahan</flux:badge>
                        @else
                            <flux:badge :color="$reservation->statusBadgeColor()" size="sm">
                                {{ $reservation->statusLabel() }}
                            </flux:badge>
                        @endif
                    </div>

                    <div class="mt-3 space-y-1 text-sm text-zinc-600 dark:text-zinc-300">
                        <div>Tanggal: <span class="font-medium">{{ $reservation->booking_date->locale('id')->translatedFormat('d M Y') }}</span></div>
                        <div>Jam: <span class="font-medium">{{ $reservation->start_at->format('H:i') }} – {{ $reservation->end_at->format('H:i') }}</span> ({{ $reservation->duration_minutes }} menit)</div>
                        <div>Jumlah Pemain: {{ $reservation->player_count }} orang</div>
                        @if ($reservation->notes)
                            <div class="text-xs text-zinc-500 dark:text-zinc-400">Catatan: {{ $reservation->notes }}</div>
                        @endif
                    </div>

                    @if (! $reservation->payment)
                        <flux:button :href="route('payments.show', $reservation)" variant="primary" size="sm" class="mt-3 w-full" wire:navigate>
                            Ajukan Pembayaran
                        </flux:button>
                    @endif
                    @if ($reservation->reschedule_additional_amount && ! $reservation->reschedule_additional_paid && $reservation->status !== 'reschedule_requested')
                        <flux:button :href="route('payments.show', [$reservation, 'additional' => 1])" variant="primary" size="sm" class="mt-3 w-full" wire:navigate>
                            Bayar Rp{{ number_format($reservation->reschedule_additional_amount, 0, ',', '.') }}
                        </flux:button>
                    @elseif ($reservation->status !== 'reschedule_requested' && $reservation->reschedule_refund_amount)
                        <div class="mt-3 rounded-lg bg-emerald-50 p-2 text-xs text-emerald-700">
                            Jadwal baru memiliki tarif yang lebih murah. Sebagai kompensasi selisih harga, pihak lapangan memberikan konsumsi/makanan.
                        </div>
                    @endif

                    @if (in_array($reservation->status, ['pending', 'confirmed', 'paid'], true))
                        @php
                            $hoursUntilStart = (Carbon\CarbonImmutable::parse($reservation->start_at, 'Asia/Jakarta')->getTimestamp() - Carbon\CarbonImmutable::now('Asia/Jakarta')->getTimestamp()) / 3600;
                        @endphp
                        <div class="mt-3 flex gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800">
                            @if (! $reservation->reschedule_used)
                                <flux:button wire:click="openRescheduleModal({{ $reservation->id }})" variant="outline" size="sm" class="flex-1">Ubah Jadwal</flux:button>
                            @endif
                            @if ($reservation->status === 'paid' && ! $reservation->reschedule_used && $hoursUntilStart >= (int) config('booking.cancellation_min_hours', 24))
                                <flux:button wire:click="openCancelModal({{ $reservation->id }})" variant="danger" size="sm" class="w-full">Ajukan Pembatalan</flux:button>
                            @endif
                        </div>
                        @if ($reservation->reschedule_used)
                            <div class="mt-2 text-xs text-zinc-600 dark:text-zinc-300">Jadwal sudah diubah. Pemesanan ini tidak dapat diubah jadwal lagi atau dibatalkan/direfund.</div>
                        @else
                            <div class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">Ubah jadwal hanya dapat dilakukan 1 kali. Setelah jadwal diubah, pemesanan tidak dapat dibatalkan atau direfund.</div>
                        @endif
                        @if ($reservation->status === 'paid' && ! $reservation->reschedule_used && $hoursUntilStart < (int) config('booking.cancellation_min_hours', 24))
                            <div class="mt-1 text-xs text-red-600">Pengajuan refund/pembatalan tidak dapat dilakukan karena jadwal sudah kurang dari {{ (int) config('booking.cancellation_min_hours', 24) }} jam.</div>
                        @endif
                    @elseif ($reservation->status === 'reschedule_requested')
                        <div class="mt-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-300">
                            Sedang mengajukan ubah jadwal. Pengajuan masih menunggu konfirmasi admin.
                            @if ($reservation->reschedule_refund_amount)
                                <div class="mt-1">Jadwal baru memiliki tarif yang lebih murah. Sebagai kompensasi selisih harga, pihak lapangan memberikan konsumsi/makanan.</div>
                            @elseif ($reservation->reschedule_additional_amount)
                                <div class="mt-1">Pembayaran tambahan jika disetujui: Rp{{ number_format($reservation->reschedule_additional_amount, 0, ',', '.') }}.</div>
                            @endif
                        </div>
                    @endif
                    @if ($reservation->cancellation_rejection_reason)
                        <div class="mt-2 text-xs text-red-600">Alasan penolakan: {{ $reservation->cancellation_rejection_reason }}</div>
                    @endif
                </div>
            @endforeach
        </div>

        {{-- Tampilan Tabel untuk Tablet & Desktop --}}
        <div class="hidden overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-xs md:block dark:border-zinc-700 dark:bg-zinc-900">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-800/50">
                            <th class="px-4 py-3 text-left font-semibold text-zinc-600 dark:text-zinc-300">No. Pemesanan</th>
                            <th class="px-4 py-3 text-left font-semibold text-zinc-600 dark:text-zinc-300">Lapangan</th>
                            <th class="px-4 py-3 text-left font-semibold text-zinc-600 dark:text-zinc-300">Tanggal</th>
                            <th class="px-4 py-3 text-left font-semibold text-zinc-600 dark:text-zinc-300">Jam</th>
                            <th class="px-4 py-3 text-left font-semibold text-zinc-600 dark:text-zinc-300">Pemain</th>
                            <th class="px-4 py-3 text-left font-semibold text-zinc-600 dark:text-zinc-300">Status</th>
                            <th class="px-4 py-3 text-center font-semibold text-zinc-600 dark:text-zinc-300">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($this->reservations as $reservation)
                            <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800/30">
                                <td class="px-4 py-3 font-mono text-xs text-zinc-600 dark:text-zinc-300">
                                    {{ $reservation->reservation_number }}
                                </td>
                                <td class="px-4 py-3 font-medium text-zinc-900 dark:text-white">
                                    {{ $reservation->court?->name ?? '-' }}
                                </td>
                                <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300">
                                    {{ $reservation->booking_date->locale('id')->translatedFormat('d M Y') }}
                                </td>
                                <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300">
                                    {{ $reservation->start_at->format('H:i') }} – {{ $reservation->end_at->format('H:i') }}
                                </td>
                                <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300">
                                    {{ $reservation->player_count }} orang
                                </td>
                                <td class="px-4 py-3">
                                    @if ($reservation->status !== 'reschedule_requested' && $reservation->reschedule_additional_amount && ! $reservation->reschedule_additional_paid)
                                        <flux:badge color="amber" size="sm" title="Reschedule disetujui — pembayaran tambahan Rp{{ number_format($reservation->reschedule_additional_amount, 0, ',', '.') }}">Pembayaran Tambahan</flux:badge>
                                    @else
                                        <flux:badge :color="$reservation->statusBadgeColor()" size="sm">
                                            {{ $reservation->statusLabel() }}
                                        </flux:badge>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-center">
                                    @if (! $reservation->payment)
                                        <flux:button :href="route('payments.show', $reservation)" variant="primary" size="sm" wire:navigate>
                                            Ajukan Pembayaran
                                        </flux:button>
                                    @endif
                                    @if ($reservation->reschedule_additional_amount && ! $reservation->reschedule_additional_paid && $reservation->status !== 'reschedule_requested')
                                        <flux:button :href="route('payments.show', [$reservation, 'additional' => 1])" variant="primary" size="sm" wire:navigate>
                                            Bayar Rp{{ number_format($reservation->reschedule_additional_amount, 0, ',', '.') }}
                                        </flux:button>
                                    @elseif ($reservation->status !== 'reschedule_requested' && $reservation->reschedule_refund_amount)
                                        <div class="mt-1 text-xs text-emerald-700">Jadwal baru memiliki tarif yang lebih murah. Sebagai kompensasi selisih harga, pihak lapangan memberikan konsumsi/makanan.</div>
                                    @endif
                                    @if (in_array($reservation->status, ['pending', 'confirmed', 'paid'], true))
                                        @php
                                            $hoursUntilStart = (Carbon\CarbonImmutable::parse($reservation->start_at, 'Asia/Jakarta')->getTimestamp() - Carbon\CarbonImmutable::now('Asia/Jakarta')->getTimestamp()) / 3600;
                                        @endphp
                                        @if (! $reservation->reschedule_used)
                                            <flux:button
                                                wire:click="openRescheduleModal({{ $reservation->id }})"
                                                variant="outline"
                                                size="sm"
                                            >
                                                Ubah Jadwal
                                            </flux:button>
                                        @endif
                                        @if ($reservation->status === 'paid' && ! $reservation->reschedule_used && $hoursUntilStart >= (int) config('booking.cancellation_min_hours', 24))
                                            <flux:button
                                                wire:click="openCancelModal({{ $reservation->id }})"
                                                variant="danger"
                                                size="sm"
                                                icon="x-circle"
                                            >
                                                Ajukan Pembatalan
                                            </flux:button>
                                        @endif
                                        @if ($reservation->reschedule_used)
                                            <div class="mt-1 text-xs text-zinc-600">Sudah diubah jadwal; tidak dapat diubah lagi atau dibatalkan/direfund.</div>
                                        @endif
                                        @if ($reservation->status === 'paid' && ! $reservation->reschedule_used && $hoursUntilStart < (int) config('booking.cancellation_min_hours', 24))
                                            <div class="mt-1 text-xs text-red-600">Pengajuan refund/pembatalan tidak dapat dilakukan karena jadwal sudah kurang dari {{ (int) config('booking.cancellation_min_hours', 24) }} jam.</div>
                                        @endif
                                    @elseif ($reservation->status === 'reschedule_requested')
                                        <div class="text-xs text-amber-700">Sedang mengajukan ubah jadwal — menunggu konfirmasi admin.</div>
                                        @if ($reservation->reschedule_refund_amount)
                                            <div class="mt-1 text-xs">Jadwal baru memiliki tarif yang lebih murah. Sebagai kompensasi selisih harga, pihak lapangan memberikan konsumsi/makanan.</div>
                                        @elseif ($reservation->reschedule_additional_amount)
                                            <div class="mt-1 text-xs">Pembayaran tambahan: Rp{{ number_format($reservation->reschedule_additional_amount, 0, ',', '.') }}</div>
                                        @endif
                                    @else
                                        <span class="text-xs text-zinc-400">—</span>
                                    @endif
                                    @if ($reservation->cancellation_rejection_reason)
                                        <div class="mt-1 text-xs text-red-600">{{ $reservation->cancellation_rejection_reason }}</div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div>
            {{ $this->reservations->links() }}
        </div>
    @endif

    <flux:modal wire:model="showCancelModal" class="md:w-[440px]">
        <div class="space-y-4">
            <div>
                <flux:heading size="lg" class="font-bold text-red-600 dark:text-red-400">Ajukan Pembatalan</flux:heading>
                <flux:subheading class="mt-1">Pesanan <strong>{{ $cancelReservationNumber }}</strong></flux:subheading>
            </div>

            <div class="rounded-lg bg-zinc-50 p-3 text-sm dark:bg-zinc-800">
                <div class="flex justify-between"><span>Total bayar</span><strong>Rp{{ $cancelTotal }}</strong></div>
                <div class="flex justify-between"><span>Potongan {{ 100 - (float) config('booking.cancellation_refund_percent', 75) }}%</span><span>Rp{{ $cancelDeduction }}</span></div>
                <div class="flex justify-between border-t pt-2 mt-2"><span>Jumlah refund</span><strong>Rp{{ $cancelRefund }}</strong></div>
            </div>

            <flux:field>
                <flux:label>Alasan Pembatalan (Wajib)</flux:label>
                <flux:textarea wire:model="cancelReason" rows="3" placeholder="Contoh: Ada perubahan jadwal tim" />
            </flux:field>

            <div class="flex justify-end gap-2">
                <flux:button type="button" wire:click="$set('showCancelModal', false)" variant="ghost">
                    Kembali
                </flux:button>
                <flux:button wire:click="confirmCancel" variant="danger" size="sm" icon="x-circle" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="confirmCancel">Ajukan Pembatalan</span>
                    <span wire:loading wire:target="confirmCancel">Mengirim...</span>
                </flux:button>
            </div>
        </div>
    </flux:modal>

    <flux:modal wire:model="showRescheduleModal" class="md:w-[520px]">
        <div class="space-y-4">
            <div>
                <flux:heading size="lg" class="font-bold">Ubah Jadwal Pemesanan</flux:heading>
                <flux:subheading class="mt-1">Pesanan <strong>{{ $rescheduleReservationNumber }}</strong></flux:subheading>
            </div>

            <flux:field>
                <flux:label>Lapangan</flux:label>
                <flux:select wire:model.live="rescheduleCourtId" required>
                    @foreach ($this->rescheduleCourts as $court)
                        <flux:select.option value="{{ $court->id }}">{{ $court->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:error name="court_id" />
            </flux:field>

            <flux:field>
                <flux:label>Tanggal</flux:label>
                <flux:input type="date" wire:model.live="rescheduleDate" required />
                <flux:error name="booking_date" />
            </flux:field>

            <div class="grid grid-cols-2 gap-3">
                <flux:field>
                    <flux:label>Jam Mulai</flux:label>
                    <flux:input type="time" wire:model.live="rescheduleStartTime" required />
                    <flux:error name="start_time" />
                </flux:field>
                <flux:field>
                    <flux:label>Jam Selesai</flux:label>
                    <flux:input type="time" wire:model.live="rescheduleEndTime" required />
                    <flux:error name="end_time" />
                </flux:field>
            </div>

            <div class="space-y-2 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                <div class="text-sm font-semibold text-zinc-900 dark:text-white">Jam Tersedia</div>
                @if (count($this->rescheduleAvailableSlots) === 0)
                    <div class="text-xs text-zinc-500">Tidak ada slot tersedia untuk pilihan ini.</div>
                @else
                    <div class="grid grid-cols-3 gap-2">
                        @foreach ($this->rescheduleAvailableSlots as $slot)
                            <button
                                type="button"
                                wire:click="selectRescheduleSlot('{{ $slot['start'] }}', '{{ $slot['end'] }}')"
                                @disabled(! $slot['available'])
                                class="rounded-lg border px-2 py-2 text-xs {{ $slot['available'] ? ($rescheduleStartTime === $slot['start'] && $rescheduleEndTime === $slot['end'] ? 'border-emerald-600 bg-emerald-50 font-semibold text-emerald-800' : 'border-emerald-200 text-emerald-700 hover:border-emerald-500') : 'cursor-not-allowed border-zinc-200 bg-zinc-100 text-zinc-400' }}"
                            >
                                {{ $slot['start'] }}–{{ $slot['end'] }}
                                <span class="block">{{ $slot['available'] ? 'Tersedia' : 'Tidak tersedia' }}</span>
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>

            @if ($this->rescheduleEstimate['valid'])
                <div class="rounded-lg border border-blue-200 bg-blue-50 p-3 text-sm dark:border-blue-900 dark:bg-blue-950/30">
                    <div class="flex justify-between"><span>Harga pemesanan lama</span><strong>Rp{{ number_format($this->rescheduleEstimate['old_amount'], 0, ',', '.') }}</strong></div>
                    <div class="flex justify-between"><span>Harga jadwal baru</span><strong>Rp{{ number_format($this->rescheduleEstimate['new_amount'], 0, ',', '.') }}</strong></div>
                    @if ($this->rescheduleEstimate['type'] === 'refund')
                        <div class="mt-2 border-t border-blue-200 pt-2 font-semibold text-emerald-700">
                            Jadwal baru memiliki tarif yang lebih murah. Sebagai kompensasi selisih harga, pihak lapangan memberikan konsumsi/makanan.
                        </div>
                    @elseif ($this->rescheduleEstimate['type'] === 'additional')
                        <div class="mt-2 border-t border-blue-200 pt-2 font-semibold text-amber-700">
                            Jadwal baru lebih mahal. Pembayaran tambahan: Rp{{ number_format($this->rescheduleEstimate['difference'], 0, ',', '.') }}.
                        </div>
                    @else
                        <div class="mt-2 border-t border-blue-200 pt-2 font-semibold">Harga tidak berubah.</div>
                    @endif
                </div>
            @endif

            @error('status') <div class="text-sm text-red-600">{{ $message }}</div> @enderror

            <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-300">
                Pengajuan ubah jadwal hanya dapat dilakukan 1 kali. Setelah disetujui dan jadwal diubah, pemesanan tidak dapat dibatalkan atau direfund.
            </div>

            <div class="flex justify-end gap-2">
                <flux:button type="button" wire:click="$set('showRescheduleModal', false)" variant="ghost">Kembali</flux:button>
                <flux:button wire:click="confirmReschedule" variant="primary" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="confirmReschedule">Ajukan Ubah Jadwal</span>
                    <span wire:loading wire:target="confirmReschedule">Menyimpan...</span>
                </flux:button>
            </div>
        </div>
    </flux:modal>
</div>
