<?php

namespace App\Livewire\Customer;

use App\Models\Court;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Daftar Lapangan')]
class CourtIndex extends Component
{
    public string $search = '';

    public string $courtType = '';

    /**
     * @return Collection<int, Court>
     */
    #[Computed]
    public function courts(): Collection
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
            ->when($this->courtType !== '', fn ($query) => $query->where('court_type', $this->courtType))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function todayDayOfWeek(): int
    {
        return CarbonImmutable::today()->dayOfWeek;
    }

    public function render(): View
    {
        return view('livewire.customer.court-index')
            ->layout('layouts.app', ['title' => 'Daftar Lapangan']);
    }
}
