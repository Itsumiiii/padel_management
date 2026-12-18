<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl" class="font-bold">Kelola Pemesanan</flux:heading>
            <flux:subheading>Saring pemesanan berdasarkan tanggal, lapangan, atau status dan perbarui statusnya.</flux:subheading>
        </div>

        <flux:button wire:click="resetFilters" variant="outline" size="sm" icon="arrow-path" class="w-full sm:w-auto">
            Reset Filter
        </flux:button>
    </div>

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <flux:input
            wire:model.live.debounce.300ms="search"
            placeholder="Cari no. pemesanan atau pelanggan..."
            icon="magnifying-glass"
            clearable
        />

        <flux:input type="date" wire:model.live="filterDate" />

        <flux:select wire:model.live="filterCourtId">
            <flux:select.option value="">Semua Lapangan</flux:select.option>
            @foreach ($this->courts as $court)
                <flux:select.option value="{{ $court->id }}">{{ $court->name }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="filterStatus">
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

    @if ($errorMessage)
        <flux:callout variant="danger" icon="exclamation-triangle" heading="Perubahan Status Ditolak">
            <flux:callout.text>{{ $errorMessage }}</flux:callout.text>
        </flux:callout>
    @endif

    @if ($this->reservations->isEmpty())
        <flux:callout variant="secondary" icon="information-circle" heading="Tidak ada pemesanan">
            <flux:callout.text>Belum ada data pemesanan yang cocok dengan filter yang dipilih.</flux:callout.text>
        </flux:callout>
    @else
        {{-- Tampilan Kartu Mobile --}}
        <div class="grid gap-3 md:hidden">
            @foreach ($this->reservations as $reservation)
                <div class="rounded-xl border border-zinc-200 bg-white p-4 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="font-mono text-xs text-zinc-500 dark:text-zinc-400">{{ $reservation->reservation_number }}</div>
                            <div class="font-semibold text-zinc-900 dark:text-white">{{ $reservation->user?->name ?? 'Tanpa Akun' }}</div>
                            <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $reservation->court?->name ?? '-' }}</div>
                        </div>
                        <flux:badge :color="$reservation->statusBadgeColor()" size="sm">
                            {{ $reservation->statusLabel() }}
                        </flux:badge>
                    </div>

                    <div class="mt-2 space-y-1 text-sm text-zinc-600 dark:text-zinc-300">
                        <div>Tanggal: {{ $reservation->booking_date->locale('id')->translatedFormat('d M Y') }}</div>
                        <div>Jam: {{ $reservation->start_at->format('H:i') }} – {{ $reservation->end_at->format('H:i') }}</div>
                        <div>Pemain: {{ $reservation->player_count }} orang</div>
                    </div>

                    @if ($reservation->payment)
                        <div class="mt-2 text-sm">
                            <div>Pembayaran: {{ $reservation->payment->method }} · Rp{{ number_format($reservation->payment->amount, 0, ',', '.') }}</div>
                            @if ($reservation->payment->proof_path)
                                <a class="text-blue-600 underline" href="{{ asset('storage/'.$reservation->payment->proof_path) }}" target="_blank">Lihat bukti pembayaran</a>
                            @endif
                        </div>
                    @endif

                    <div class="mt-3 flex flex-wrap gap-2 border-t border-zinc-100 pt-3 dark:border-zinc-800">
                        @if ($reservation->status === 'pending')
                            <flux:button wire:click="changeStatus({{ $reservation->id }}, 'confirmed')" wire:loading.attr="disabled" wire:target="changeStatus" variant="primary" size="sm" class="flex-1">Konfirmasi</flux:button>
                            <flux:button wire:click="changeStatus({{ $reservation->id }}, 'cancelled')" wire:loading.attr="disabled" wire:target="changeStatus" variant="danger" size="sm" class="flex-1">Batalkan</flux:button>
                        @elseif ($reservation->status === 'confirmed')
                            <flux:button wire:click="markPaid({{ $reservation->id }})" wire:loading.attr="disabled" wire:target="markPaid" variant="primary" size="sm" class="flex-1">Tandai Lunas</flux:button>
                        @elseif ($reservation->status === 'cancellation_requested')
                            <div class="w-full text-sm">Alasan: {{ $reservation->cancellation_reason }}</div>
                            <div class="w-full text-sm">Total: Rp{{ number_format($reservation->total_amount ?? 0, 0, ',', '.') }} · Refund: Rp{{ number_format($reservation->refund_amount ?? 0, 0, ',', '.') }}</div>
                            <flux:button wire:click="approveCancellation({{ $reservation->id }})" wire:loading.attr="disabled" wire:target="approveCancellation" variant="danger" size="sm" class="flex-1">Setujui</flux:button>
                            <flux:button wire:click="openRejectModal({{ $reservation->id }})" variant="outline" size="sm" class="flex-1">Tolak</flux:button>
                        @elseif ($reservation->status === 'reschedule_requested')
                            <div class="w-full text-sm">
                                Pengajuan ke {{ $reservation->reschedule_court_id ? $reservation->rescheduleCourt?->name : '-' }},
                                {{ $reservation->reschedule_booking_date?->locale('id')->translatedFormat('d M Y') }}
                                {{ $reservation->reschedule_start_at?->format('H:i') }}–{{ $reservation->reschedule_end_at?->format('H:i') }}
                            </div>
                            @if ($reservation->reschedule_refund_amount)
                                <div class="w-full text-sm text-emerald-700">Jadwal baru memiliki tarif yang lebih murah. Sebagai kompensasi selisih harga, pihak lapangan memberikan konsumsi/makanan.</div>
                            @elseif ($reservation->reschedule_additional_amount)
                                <div class="w-full text-sm text-amber-700">Pembayaran tambahan: Rp{{ number_format($reservation->reschedule_additional_amount, 0, ',', '.') }}</div>
                            @endif
                            <flux:button wire:click="approveReschedule({{ $reservation->id }})" variant="primary" size="sm" class="flex-1">Setujui</flux:button>
                            <flux:button wire:click="rejectReschedule({{ $reservation->id }})" variant="outline" size="sm" class="flex-1">Tolak</flux:button>
                        @elseif ($reservation->status === 'cancelled')
                            <flux:button wire:click="markRefundCompleted({{ $reservation->id }})" wire:loading.attr="disabled" wire:target="markRefundCompleted" variant="primary" size="sm" class="flex-1">Tandai Refund Selesai</flux:button>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Tampilan Tabel Desktop --}}
        <div class="hidden overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-xs md:block dark:border-zinc-700 dark:bg-zinc-900">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-800/50">
                            <th class="px-4 py-3 text-left font-semibold text-zinc-600 dark:text-zinc-300">No. Pemesanan</th>
                            <th class="px-4 py-3 text-left font-semibold text-zinc-600 dark:text-zinc-300">Pelanggan</th>
                            <th class="px-4 py-3 text-left font-semibold text-zinc-600 dark:text-zinc-300">Lapangan</th>
                            <th class="px-4 py-3 text-left font-semibold text-zinc-600 dark:text-zinc-300">Tanggal</th>
                            <th class="px-4 py-3 text-left font-semibold text-zinc-600 dark:text-zinc-300">Jam</th>
                            <th class="px-4 py-3 text-left font-semibold text-zinc-600 dark:text-zinc-300">Status</th>
                            <th class="px-4 py-3 text-left font-semibold text-zinc-600 dark:text-zinc-300">Pembayaran</th>
                            <th class="px-4 py-3 text-center font-semibold text-zinc-600 dark:text-zinc-300">Ubah Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($this->reservations as $reservation)
                            <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800/30">
                                <td class="px-4 py-3 font-mono text-xs text-zinc-600 dark:text-zinc-300">
                                    {{ $reservation->reservation_number }}
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-zinc-900 dark:text-white">{{ $reservation->user?->name ?? 'Tanpa Akun' }}</div>
                                    <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $reservation->user?->email ?? '-' }}</div>
                                </td>
                                <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300">{{ $reservation->court?->name ?? '-' }}</td>
                                <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300">{{ $reservation->booking_date->locale('id')->translatedFormat('d M Y') }}</td>
                                <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300">
                                    {{ $reservation->start_at->format('H:i') }} – {{ $reservation->end_at->format('H:i') }}
                                </td>
                                <td class="px-4 py-3">
                                    <flux:badge :color="$reservation->statusBadgeColor()" size="sm">
                                        {{ $reservation->statusLabel() }}
                                    </flux:badge>
                                </td>
                                <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300">
                                    @if ($reservation->payment)
                                        <div>{{ $reservation->payment->method }}</div>
                                        <div>Rp{{ number_format($reservation->payment->amount, 0, ',', '.') }}</div>
                                        @if ($reservation->payment->proof_path)
                                            <a class="text-blue-600 underline" href="{{ asset('storage/'.$reservation->payment->proof_path) }}" target="_blank">Lihat bukti</a>
                                        @endif
                                    @else
                                        <span class="text-zinc-400">Belum ada</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center justify-center gap-1.5">
                                        @if ($reservation->status === 'pending')
                                            <flux:button wire:click="changeStatus({{ $reservation->id }}, 'confirmed')" wire:loading.attr="disabled" wire:target="changeStatus" variant="primary" size="xs">Konfirmasi</flux:button>
                                            <flux:button wire:click="changeStatus({{ $reservation->id }}, 'cancelled')" wire:loading.attr="disabled" wire:target="changeStatus" variant="danger" size="xs">Batalkan</flux:button>
                                        @elseif ($reservation->status === 'confirmed')
                                            <flux:button wire:click="markPaid({{ $reservation->id }})" wire:loading.attr="disabled" wire:target="markPaid" variant="primary" size="xs">Tandai Lunas</flux:button>
                                        @elseif ($reservation->status === 'cancellation_requested')
                                            <div class="w-full text-xs">
                                                <div>{{ $reservation->cancellation_reason }}</div>
                                                <div>Total: Rp{{ number_format($reservation->total_amount ?? 0, 0, ',', '.') }} · Refund: Rp{{ number_format($reservation->refund_amount ?? 0, 0, ',', '.') }}</div>
                                            </div>
                                            <flux:button wire:click="approveCancellation({{ $reservation->id }})" wire:loading.attr="disabled" wire:target="approveCancellation" variant="danger" size="xs">Setujui</flux:button>
                                            <flux:button wire:click="openRejectModal({{ $reservation->id }})" variant="outline" size="xs">Tolak</flux:button>
                                        @elseif ($reservation->status === 'reschedule_requested')
                                            <div class="w-full text-xs">
                                                {{ $reservation->reschedule_booking_date?->locale('id')->translatedFormat('d M Y') }}
                                                {{ $reservation->reschedule_start_at?->format('H:i') }}–{{ $reservation->reschedule_end_at?->format('H:i') }}
                                                @if ($reservation->reschedule_refund_amount) · Jadwal baru memiliki tarif yang lebih murah. Sebagai kompensasi selisih harga, pihak lapangan memberikan konsumsi/makanan. @elseif ($reservation->reschedule_additional_amount) · Tambahan Rp{{ number_format($reservation->reschedule_additional_amount, 0, ',', '.') }} @endif
                                            </div>
                                            <flux:button wire:click="approveReschedule({{ $reservation->id }})" variant="primary" size="xs">Setujui</flux:button>
                                            <flux:button wire:click="rejectReschedule({{ $reservation->id }})" variant="outline" size="xs">Tolak</flux:button>
                                        @elseif ($reservation->status === 'cancelled')
                                            <flux:button wire:click="markRefundCompleted({{ $reservation->id }})" wire:loading.attr="disabled" wire:target="markRefundCompleted" variant="primary" size="xs">Tandai Refund Selesai</flux:button>
                                        @endif
                                    </div>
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

        <flux:modal wire:model="showRejectModal" class="md:w-[440px]">
            <div class="space-y-4">
                <flux:heading size="lg">Tolak Pembatalan</flux:heading>
                <flux:field>
                    <flux:label>Alasan Penolakan (Wajib)</flux:label>
                    <flux:textarea wire:model="rejectReason" rows="3" />
                </flux:field>
                @error('rejectReason') <div class="text-sm text-red-600">{{ $message }}</div> @enderror
                <div class="flex justify-end gap-2">
                    <flux:button wire:click="$set('showRejectModal', false)" variant="ghost">Batal</flux:button>
                    <flux:button wire:click="rejectCancellation" variant="danger" wire:loading.attr="disabled">Tolak</flux:button>
                </div>
            </div>
        </flux:modal>
</div>
