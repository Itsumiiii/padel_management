<?php

namespace App\Livewire\Admin;

use App\Models\Court;
use App\Models\CourtOperatingHour;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Admin Lapangan')]
class CourtManager extends Component
{
    use WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public bool $showFormModal = false;

    public ?int $courtId = null;

    public string $code = '';

    public string $name = '';

    public string $location = '';

    public string $courtType = 'indoor';

    public int $weekdayPrice = 150000;

    public int $sortOrder = 0;

    public bool $isActive = true;

    public string $notes = '';

    /**
     * @var array<int, array{open_time: string, close_time: string, is_closed: bool}>
     */
    public array $operatingHours = [];

    public function mount(): void
    {
        $this->resetOperatingHours();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, Court>
     */
    #[Computed]
    public function courts(): LengthAwarePaginator
    {
        return Court::query()
            ->with('operatingHours')
            ->when($this->search !== '', function ($query): void {
                $term = "%{$this->search}%";
                $query->where(function ($subQuery) use ($term): void {
                    $subQuery->where('name', 'like', $term)
                        ->orWhere('code', 'like', $term)
                        ->orWhere('location', 'like', $term);
                });
            })
            ->when($this->statusFilter === 'active', fn ($query) => $query->where('is_active', true))
            ->when($this->statusFilter === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(10);
    }

    public function openCreateModal(): void
    {
        $this->authorize('create', Court::class);
        $this->resetForm();
        $this->showFormModal = true;
    }

    public function openEditModal(int $id): void
    {
        $court = Court::query()->with('operatingHours')->findOrFail($id);
        $this->authorize('update', $court);

        $this->courtId = $court->id;
        $this->code = $court->code;
        $this->name = $court->name;
        $this->location = (string) ($court->location ?? '');
        $this->courtType = $court->court_type;
        $this->weekdayPrice = (int) $court->weekday_price;
        $this->sortOrder = $court->sort_order;
        $this->isActive = $court->is_active;
        $this->notes = (string) ($court->notes ?? '');

        $this->resetOperatingHours();
        foreach ($court->operatingHours as $hour) {
            $this->operatingHours[$hour->day_of_week] = [
                'open_time' => substr($hour->open_time, 0, 5),
                'close_time' => substr($hour->close_time, 0, 5),
                'is_closed' => $hour->is_closed,
            ];
        }

        $this->resetValidation();
        $this->showFormModal = true;
    }

    public function save(): void
    {
        $existingCourt = $this->courtId ? Court::query()->findOrFail($this->courtId) : null;

        if ($existingCourt) {
            $this->authorize('update', $existingCourt);
        } else {
            $this->authorize('create', Court::class);
        }

        foreach ($this->operatingHours as $day => $row) {
            foreach (['open_time', 'close_time'] as $field) {
                $val = trim((string) $row[$field]);
                if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $val) === 1) {
                    $this->operatingHours[$day][$field] = substr($val, 0, 5);
                }
            }
        }

        $validated = $this->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('courts', 'code')->ignore($this->courtId)],
            'name' => ['required', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'courtType' => ['required', Rule::in(array_keys(Court::courtTypeOptions()))],
            'weekdayPrice' => ['required', 'integer', 'min:0'],
            'sortOrder' => ['required', 'integer', 'min:0', 'max:9999'],
            'isActive' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'operatingHours' => ['required', 'array'],
            'operatingHours.*.open_time' => ['required', 'date_format:H:i'],
            'operatingHours.*.close_time' => ['required', 'date_format:H:i'],
            'operatingHours.*.is_closed' => ['boolean'],
        ], [
            'code.required' => 'Kode lapangan wajib diisi.',
            'code.unique' => 'Kode lapangan sudah digunakan.',
            'name.required' => 'Nama lapangan wajib diisi.',
            'courtType.required' => 'Tipe lapangan wajib dipilih.',
            'sortOrder.required' => 'Urutan tampilan wajib diisi.',
            'operatingHours.*.open_time.required' => 'Jam buka wajib diisi.',
            'operatingHours.*.open_time.date_format' => 'Format jam buka harus JJ:MM.',
            'operatingHours.*.close_time.required' => 'Jam tutup wajib diisi.',
            'operatingHours.*.close_time.date_format' => 'Format jam tutup harus JJ:MM.',
        ]);

        foreach (CourtOperatingHour::dayNames() as $day => $dayName) {
            $row = $this->operatingHours[$day] ?? null;
            if (! $row) {
                continue;
            }
            if (! $row['is_closed'] && $row['close_time'] <= $row['open_time']) {
                $this->addError("operatingHours.{$day}.close_time", "Jam tutup hari {$dayName} harus setelah jam buka.");

                return;
            }
        }

        DB::transaction(function () use ($existingCourt, $validated): void {
            $payload = [
                'code' => strtoupper(trim($validated['code'])),
                'name' => trim($validated['name']),
                'location' => $validated['location'] !== '' ? trim((string) $validated['location']) : null,
                'court_type' => $validated['courtType'],
                'weekday_price' => (int) $validated['weekdayPrice'],
                'sort_order' => (int) $validated['sortOrder'],
                'is_active' => (bool) $validated['isActive'],
                'notes' => $validated['notes'] !== '' ? trim((string) $validated['notes']) : null,
            ];

            if ($existingCourt) {
                $existingCourt->update($payload);
                $court = $existingCourt;
            } else {
                $court = Court::query()->create($payload);
            }

            foreach (range(0, 6) as $day) {
                $hour = $this->operatingHours[$day] ?? [
                    'open_time' => '07:00',
                    'close_time' => '22:00',
                    'is_closed' => false,
                ];

                CourtOperatingHour::query()->updateOrCreate(
                    [
                        'court_id' => $court->id,
                        'day_of_week' => $day,
                    ],
                    [
                        'open_time' => $hour['open_time'].':00',
                        'close_time' => $hour['close_time'].':00',
                        'is_closed' => $hour['is_closed'],
                    ],
                );
            }
        });

        $this->showFormModal = false;
        $this->resetForm();
        unset($this->courts);

        Flux::toast(
            variant: 'success',
            text: $existingCourt ? 'Data lapangan berhasil diperbarui.' : 'Lapangan baru berhasil ditambahkan.',
        );
    }

    public function toggleStatus(int $id): void
    {
        $court = Court::query()->findOrFail($id);
        $this->authorize('update', $court);

        $court->update([
            'is_active' => ! $court->is_active,
        ]);

        unset($this->courts);

        Flux::toast(
            variant: 'success',
            text: $court->is_active ? "Lapangan {$court->name} diaktifkan." : "Lapangan {$court->name} dinonaktifkan.",
        );
    }

    private function resetForm(): void
    {
        $this->courtId = null;
        $this->code = '';
        $this->name = '';
        $this->location = '';
        $this->courtType = 'indoor';
        $this->weekdayPrice = 150000;
        $this->sortOrder = 0;
        $this->isActive = true;
        $this->notes = '';
        $this->resetOperatingHours();
        $this->resetValidation();
    }

    private function resetOperatingHours(): void
    {
        $this->operatingHours = [];
        foreach (range(0, 6) as $day) {
            $this->operatingHours[$day] = [
                'open_time' => '07:00',
                'close_time' => '22:00',
                'is_closed' => false,
            ];
        }
    }

    public function render(): View
    {
        return view('livewire.admin.court-manager')
            ->layout('layouts.app', ['title' => 'Admin Lapangan']);
    }
}
