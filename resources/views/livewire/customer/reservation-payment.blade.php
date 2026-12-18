<div class="mx-auto flex max-w-3xl flex-col gap-6">
    <div>
        <flux:heading size="xl" class="font-bold">{{ $additionalPayment ? 'Pembayaran Tambahan Reschedule' : 'Pembayaran Pemesanan' }}</flux:heading>
        <flux:subheading>{{ $additionalPayment ? 'Bayarkan selisih harga setelah pengajuan ubah jadwal disetujui admin.' : 'Periksa rincian pesanan dan kirim pembayaran. Bukti pembayaran bersifat opsional.' }}</flux:subheading>
    </div>

    <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
        <flux:heading size="lg">Detail Pesanan</flux:heading>
        <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
            <div><dt class="text-zinc-500">Lapangan</dt><dd class="font-medium">{{ $courtName }}</dd></div>
            <div><dt class="text-zinc-500">Tanggal</dt><dd class="font-medium">{{ Carbon\CarbonImmutable::parse($bookingDate)->locale('id')->translatedFormat('d M Y') }}</dd></div>
            <div><dt class="text-zinc-500">Jam</dt><dd class="font-medium">{{ Carbon\CarbonImmutable::parse($startAt)->format('H:i') }}–{{ Carbon\CarbonImmutable::parse($endAt)->format('H:i') }}</dd></div>
            <div><dt class="text-zinc-500">Durasi</dt><dd class="font-medium">{{ round($durationMinutes / 60, 2) }} jam</dd></div>
        </dl>
    </div>

    <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
        <flux:heading size="lg">Rincian Harga</flux:heading>
        <div class="mt-4 divide-y text-sm">
            @foreach ($priceBreakdown as $item)
                <div class="flex items-center justify-between py-2">
                    <div><div class="font-medium">{{ $item['time'] }}</div><div class="text-xs text-zinc-500">{{ $item['type'] }}</div></div>
                    <div class="font-medium">Rp{{ number_format($item['amount'], 0, ',', '.') }}</div>
                </div>
            @endforeach
        </div>
        <div class="mt-4 flex items-center justify-between border-t pt-4 text-lg font-bold">
            <span>Total Bayar</span>
            <span>Rp{{ number_format($totalAmount, 0, ',', '.') }}</span>
        </div>
    </div>

    <form wire:submit="submit" class="flex flex-col gap-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
        <flux:select wire:model="method" label="Metode Pembayaran">
            <flux:select.option value="Transfer Bank">Transfer Bank</flux:select.option>
            <flux:select.option value="E-Wallet">E-Wallet</flux:select.option>
            <flux:select.option value="Tunai">Tunai</flux:select.option>
        </flux:select>

        <flux:input type="file" wire:model="proof" label="Bukti Pembayaran (Opsional)" accept="image/*,.pdf" />
        @error('proof') <div class="text-sm text-red-600">{{ $message }}</div> @enderror

        <flux:button type="submit" variant="primary" wire:loading.attr="disabled">
            <span wire:loading.remove wire:target="submit">Kirim Pembayaran</span>
            <span wire:loading wire:target="submit">Mengirim...</span>
        </flux:button>
    </form>
</div>
