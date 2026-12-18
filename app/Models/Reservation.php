<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ReservationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $reservation_number
 * @property int|null $user_id
 * @property int $court_id
 * @property CarbonImmutable $booking_date
 * @property CarbonImmutable $start_at
 * @property CarbonImmutable $end_at
 * @property int $duration_minutes
 * @property int $player_count
 * @property string $status
 * @property string $source
 * @property string|null $notes
 * @property CarbonImmutable|null $confirmed_at
 * @property CarbonImmutable|null $cancelled_at
 */
class Reservation extends Model
{
    /** @use HasFactory<ReservationFactory> */
    use HasFactory, SoftDeletes;

    public const string STATUS_PENDING = 'pending';

    public const string STATUS_CONFIRMED = 'confirmed';

    public const string STATUS_PAID = 'paid';

    public const string STATUS_COMPLETED = 'completed';

    public const string STATUS_CANCELLED = 'cancelled';

    public const string STATUS_CANCELLATION_REQUESTED = 'cancellation_requested';

    public const string STATUS_REFUND_COMPLETED = 'refund_completed';

    public const string STATUS_RESCHEDULE_REQUESTED = 'reschedule_requested';

    public const string STATUS_EXPIRED = 'expired';

    /** @var list<string> */
    public const array NON_BLOCKING_STATUSES = [
        self::STATUS_CANCELLED,
        self::STATUS_EXPIRED,
        self::STATUS_REFUND_COMPLETED,
    ];

    protected $fillable = [
        'reservation_number',
        'user_id',
        'court_id',
        'booking_date',
        'start_at',
        'end_at',
        'duration_minutes',
        'subtotal',
        'total_amount',
        'player_count',
        'status',
        'source',
        'notes',
        'confirmed_at',
        'cancelled_at',
        'cancellation_reason',
        'refund_amount',
        'cancellation_rejection_reason',
        'cancellation_requested_at',
        'cancellation_processed_at',
        'refund_completed',
        'refund_completed_at',
        'reschedule_court_id',
        'reschedule_booking_date',
        'reschedule_start_at',
        'reschedule_end_at',
        'reschedule_refund_amount',
        'reschedule_additional_amount',
        'reschedule_additional_paid',
        'reschedule_requested_at',
        'reschedule_previous_status',
        'reschedule_used',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'booking_date' => 'date',
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'duration_minutes' => 'integer',
            'player_count' => 'integer',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'cancellation_requested_at' => 'datetime',
            'cancellation_processed_at' => 'datetime',
            'refund_completed' => 'boolean',
            'refund_completed_at' => 'datetime',
            'reschedule_booking_date' => 'date',
            'reschedule_start_at' => 'datetime',
            'reschedule_end_at' => 'datetime',
            'reschedule_refund_amount' => 'decimal:2',
            'reschedule_additional_amount' => 'decimal:2',
            'reschedule_additional_paid' => 'boolean',
            'reschedule_requested_at' => 'datetime',
            'reschedule_used' => 'boolean',
            'refund_amount' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Reservation $reservation): void {
            if (empty($reservation->reservation_number)) {
                $reservation->reservation_number = self::generateReservationNumber();
            }
        });
    }

    /**
     * Generate a unique human-readable reservation number.
     */
    public static function generateReservationNumber(): string
    {
        return 'RSV-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Court, $this>
     */
    public function court(): BelongsTo
    {
        return $this->belongsTo(Court::class);
    }

    public function rescheduleCourt(): BelongsTo
    {
        return $this->belongsTo(Court::class, 'reschedule_court_id');
    }

    public function payment(): HasOne
    {
        return $this->hasOne(ReservationPayment::class);
    }

    /**
     * Get Indonesian labels for all reservation statuses.
     *
     * @return array<string, string>
     */
    public static function statusLabels(): array
    {
        return [
            self::STATUS_PENDING => 'Menunggu',
            self::STATUS_CONFIRMED => 'Dikonfirmasi',
            self::STATUS_PAID => 'Lunas',
            self::STATUS_COMPLETED => 'Selesai',
            self::STATUS_CANCELLED => 'Dibatalkan',
            self::STATUS_CANCELLATION_REQUESTED => 'Pengajuan Pembatalan',
            self::STATUS_REFUND_COMPLETED => 'Refund Selesai',
            self::STATUS_RESCHEDULE_REQUESTED => 'Pengajuan Ubah Jadwal',
            self::STATUS_EXPIRED => 'Kedaluwarsa',
            'checked_in' => 'Check-in',
            'no_show' => 'Tidak Hadir',
        ];
    }

    /**
     * Get the Indonesian label for this reservation's status.
     */
    public function statusLabel(): string
    {
        return self::statusLabels()[$this->status] ?? ucfirst((string) $this->status);
    }

    /**
     * Get the Flux badge color for this reservation's status.
     */
    public function statusBadgeColor(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'amber',
            self::STATUS_CONFIRMED => 'green',
            self::STATUS_PAID => 'green',
            self::STATUS_COMPLETED => 'blue',
            self::STATUS_CANCELLED => 'red',
            self::STATUS_CANCELLATION_REQUESTED => 'amber',
            self::STATUS_REFUND_COMPLETED => 'green',
            self::STATUS_RESCHEDULE_REQUESTED => 'amber',
            'checked_in' => 'indigo',
            default => 'zinc',
        };
    }

    /**
     * Determine whether this reservation can still be cancelled by a customer.
     */
    public function isCancellable(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    /**
     * Scope reservations that block a schedule slot (exclude cancelled & expired).
     *
     * @param  Builder<Reservation>  $query
     * @return Builder<Reservation>
     */
    public function scopeBlockingSchedule(Builder $query): Builder
    {
        return $query->whereNotIn('status', self::NON_BLOCKING_STATUSES);
    }
}
