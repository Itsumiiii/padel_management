<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl" class="font-bold">Kelola Data Lapangan</flux:heading>
            <flux:subheading>Tambah, ubah, dan atur status aktif serta jam operasional lapangan padel.</flux:subheading>
        </div>

        <flux:button wire:click="openCreateModal" variant="primary" size="sm" icon="plus" class="w-full sm:w-auto">
            Tambah Lapangan
        </flux:button>
    </div>

    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
        <flux:input
            wire:model.live.debounce.300ms="search"
            placeholder="Cari kode, nama, atau lokasi..."
            icon="magnifying-glass"
            class="w-full sm:max-w-xs"
            clearable
        />

        <flux:select wire:model.live="statusFilter" class="w-full sm:w-44">
            <flux:select.option value="">Semua Status</flux:select.option>
            <flux:select.option value="active">Aktif</flux:select.option>
            <flux:select.option value="inactive">Nonaktif</flux:select.option>
        </flux:select>
    </div>

    @if ($this->courts->isEmpty())
        <flux:callout variant="secondary" icon="information-circle" heading="Data lapangan kosong">
            <flux:callout.text>Belum ada lapangan yang sesuai dengan filter.</flux:callout.text>
        </flux:callout>
    @else
        {{-- Tampilan Kartu Mobile --}}
        <div class="grid gap-3 md:hidden">
            @foreach ($this->courts as $court)
                <div class="rounded-xl border border-zinc-200 bg-white p-4 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="font-mono text-xs text-zinc-500 dark:text-zinc-400">{{ $court->code }}</div>
                            <div class="font-semibold text-zinc-900 dark:text-white">{{ $court->name }}</div>
                        </div>
                        @if ($court->is_active)
                            <flux:badge color="green" size="sm">Aktif</flux:badge>
                        @else
                            <flux:badge color="zinc" size="sm">Nonaktif</flux:badge>
                        @endif
                    </div>

                    <div class="mt-2 flex flex-wrap gap-2">
                        <flux:badge color="indigo" size="sm">{{ $court->courtTypeLabel() }}</flux:badge>
                        @if ($court->location)
                            <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ $court->location }}</span>
                        @endif
                    </div>

                    <div class="mt-2 text-xs text-zinc-600 dark:text-zinc-300">
                        Sen–Jum: <span class="font-semibold">Rp{{ number_format($court->weekday_price, 0, ',', '.') }}/jam</span>
                        · Sab–Min (+{{ rtrim(rtrim(number_format((float) $court->weekend_percentage, 2, ',', '.'), '0'), ',') }}%): <span class="font-semibold">Rp{{ number_format($court->weekendPrice(), 0, ',', '.') }}/jam</span>
                    </div>

                    <div class="mt-3 flex gap-2 border-t border-zinc-100 pt-3 dark:border-zinc-800">
                        <flux:button wire:click="openEditModal({{ $court->id }})" variant="outline" size="sm" icon="pencil" class="flex-1">
                            Ubah
                        </flux:button>
                        <flux:button
                            wire:click="toggleStatus({{ $court->id }})"
                            variant="{{ $court->is_active ? 'danger' : 'primary' }}"
                            size="sm"
                            class="flex-1"
                        >
                            {{ $court->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                        </flux:button>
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
                            <th class="px-4 py-3 text-left font-semibold text-zinc-600 dark:text-zinc-300">Kode</th>
                            <th class="px-4 py-3 text-left font-semibold text-zinc-600 dark:text-zinc-300">Nama Lapangan</th>
                            <th class="px-4 py-3 text-left font-semibold text-zinc-600 dark:text-zinc-300">Tipe</th>
                            <th class="px-4 py-3 text-left font-semibold text-zinc-600 dark:text-zinc-300">Lokasi</th>
                            <th class="px-4 py-3 text-left font-semibold text-zinc-600 dark:text-zinc-300">Harga / Jam</th>
                            <th class="px-4 py-3 text-left font-semibold text-zinc-600 dark:text-zinc-300">Status</th>
                            <th class="px-4 py-3 text-center font-semibold text-zinc-600 dark:text-zinc-300">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($this->courts as $court)
                            <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800/30">
                                <td class="px-4 py-3 font-mono text-xs text-zinc-600 dark:text-zinc-300">{{ $court->code }}</td>
                                <td class="px-4 py-3 font-medium text-zinc-900 dark:text-white">{{ $court->name }}</td>
                                <td class="px-4 py-3">
                                    <flux:badge color="indigo" size="sm">{{ $court->courtTypeLabel() }}</flux:badge>
                                </td>
                                <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300">{{ $court->location ?? '-' }}</td>
                                <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300">
                                    <div>Sen–Jum: Rp{{ number_format($court->weekday_price, 0, ',', '.') }}</div>
                                    <div>Sab–Min (+{{ rtrim(rtrim(number_format((float) $court->weekend_percentage, 2, ',', '.'), '0'), ',') }}%): Rp{{ number_format($court->weekendPrice(), 0, ',', '.') }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    @if ($court->is_active)
                                        <flux:badge color="green" size="sm">Aktif</flux:badge>
                                    @else
                                        <flux:badge color="zinc" size="sm">Nonaktif</flux:badge>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center justify-center gap-2">
                                        <flux:button wire:click="openEditModal({{ $court->id }})" variant="outline" size="sm" icon="pencil">
                                            Ubah
                                        </flux:button>
                                        <flux:button
                                            wire:click="toggleStatus({{ $court->id }})"
                                            variant="{{ $court->is_active ? 'danger' : 'primary' }}"
                                            size="sm"
                                        >
                                            {{ $court->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </flux:button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div>
            {{ $this->courts->links() }}
        </div>
    @endif

    <flux:modal wire:model="showFormModal" class="w-full max-w-2xl">
        <form wire:submit="save" class="space-y-5">
            <div>
                <flux:heading size="lg" class="font-bold">
                    {{ $courtId ? 'Ubah Data Lapangan' : 'Tambah Lapangan Baru' }}
                </flux:heading>
                <flux:subheading>Lengkapi informasi lapangan beserta jam operasional harian.</flux:subheading>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:field>
                    <flux:label>Kode Lapangan</flux:label>
                    <flux:input wire:model="code" placeholder="Contoh: CRT-04" required />
                    <flux:error name="code" />
                </flux:field>

                <flux:field>
                    <flux:label>Nama Lapangan</flux:label>
                    <flux:input wire:model="name" placeholder="Contoh: Lapangan Padel 4" required />
                    <flux:error name="name" />
                </flux:field>

                <flux:field>
                    <flux:label>Tipe Lapangan</flux:label>
                    <flux:select wire:model="courtType" required>
                        @foreach (\App\Models\Court::courtTypeOptions() as $value => $label)
                            <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="courtType" />
                </flux:field>

                <flux:field>
                    <flux:label>Lokasi</flux:label>
                    <flux:input wire:model="location" placeholder="Contoh: Zona D" />
                    <flux:error name="location" />
                </flux:field>

                <flux:field>
                    <flux:label>Urutan Tampil</flux:label>
                    <flux:input type="number" wire:model="sortOrder" min="0" required />
                    <flux:error name="sortOrder" />
                </flux:field>

                <flux:field>
                    <flux:label>Harga Senin–Jumat / Jam</flux:label>
                    <flux:input type="number" wire:model="weekdayPrice" min="0" required />
                    <flux:error name="weekdayPrice" />
                </flux:field>

                <div class="flex items-end pb-2">
                    <flux:checkbox wire:model="isActive" label="Lapangan Aktif (dapat dipesan)" />
                </div>
            </div>

            <flux:field>
                <flux:label>Catatan / Keterangan</flux:label>
                <flux:textarea wire:model="notes" rows="2" placeholder="Keterangan fasilitas lapangan (opsional)" />
                <flux:error name="notes" />
            </flux:field>

            <div class="space-y-2">
                <flux:label>Jam Operasional Harian</flux:label>
                <div class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                    @foreach (\App\Models\CourtOperatingHour::dayNames() as $dayIndex => $dayLabel)
                        <div class="grid grid-cols-1 gap-2 p-2.5 sm:grid-cols-12 sm:items-center">
                            <div class="text-sm font-medium text-zinc-800 sm:col-span-3 dark:text-zinc-200">{{ $dayLabel }}</div>
                            <div class="flex items-center gap-2 sm:col-span-6">
                                <flux:input type="time" wire:model="operatingHours.{{ $dayIndex }}.open_time" size="sm" />
                                <span class="text-xs text-zinc-500">s/d</span>
                                <flux:input type="time" wire:model="operatingHours.{{ $dayIndex }}.close_time" size="sm" />
                            </div>
                            <div class="sm:col-span-3 sm:text-right">
                                <flux:checkbox wire:model="operatingHours.{{ $dayIndex }}.is_closed" label="Tutup" />
                            </div>
                            @error("operatingHours.{$dayIndex}.close_time")
                                <div class="text-xs text-red-600 sm:col-span-12 dark:text-red-400">{{ $message }}</div>
                            @enderror
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <flux:button type="button" wire:click="$set('showFormModal', false)" variant="ghost">
                    Batal
                </flux:button>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="save">{{ $courtId ? 'Simpan Perubahan' : 'Simpan Lapangan' }}</span>
                    <span wire:loading wire:target="save">Menyimpan...</span>
                </flux:button>
            </div>
        </form>
    </flux:modal>
</div>
