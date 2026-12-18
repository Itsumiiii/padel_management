<?php

namespace App\Models;

use Database\Factories\CourtFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Court extends Model
{
    /** @use HasFactory<CourtFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'location',
        'court_type',
        'weekday_price',
        'weekend_percentage',
        'is_active',
        'sort_order',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'weekday_price' => 'integer',
            'weekend_percentage' => 'decimal:4',
        ];
    }

    public function weekendPrice(): int
    {
        return (int) round($this->weekday_price * (1 + ((float) $this->weekend_percentage / 100)));
    }

    /**
     * @return HasMany<CourtOperatingHour, $this>
     */
    public function operatingHours(): HasMany
    {
        return $this->hasMany(CourtOperatingHour::class)->orderBy('day_of_week');
    }

    /**
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /**
     * Get all court type options in Indonesian.
     *
     * @return array<string, string>
     */
    public static function courtTypeOptions(): array
    {
        return [
            'indoor' => 'Indoor',
            'covered' => 'Semi-Outdoor',
            'outdoor' => 'Outdoor',
        ];
    }

    /**
     * Get the Indonesian label for this court's type.
     */
    public function courtTypeLabel(): string
    {
        return self::courtTypeOptions()[$this->court_type] ?? ucfirst((string) $this->court_type);
    }

    /**
     * Scope query to active courts only.
     *
     * @param  Builder<Court>  $query
     * @return Builder<Court>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
