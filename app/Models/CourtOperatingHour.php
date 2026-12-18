<?php

namespace App\Models;

use Database\Factories\CourtOperatingHourFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourtOperatingHour extends Model
{
    /** @use HasFactory<CourtOperatingHourFactory> */
    use HasFactory;

    protected $fillable = [
        'court_id',
        'day_of_week',
        'open_time',
        'close_time',
        'is_closed',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'day_of_week' => 'integer',
            'is_closed' => 'boolean',
        ];
    }

    /**
     * Indonesian day-of-week names matching Carbon/MySQL dayOfWeek (0 = Minggu .. 6 = Sabtu).
     *
     * @return array<int, string>
     */
    public static function dayNames(): array
    {
        return [
            0 => 'Minggu',
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
        ];
    }

    /**
     * Get the Indonesian day name for this operating hour row.
     */
    public function dayName(): string
    {
        return self::dayNames()[$this->day_of_week] ?? '-';
    }

    /**
     * @return BelongsTo<Court, $this>
     */
    public function court(): BelongsTo
    {
        return $this->belongsTo(Court::class);
    }
}
