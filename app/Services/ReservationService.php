<?php

namespace App\Services;

use App\Models\Court;
use App\Models\CourtOperatingHour;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReservationService
{
    /**
     * Allowed statuses that admin can set directly.
     *
     * @var list<string>
     */
    public const array ADMIN_ALLOWED_STATUSES = [
        Reservation::STATUS_CONFIRMED,
        Reservation::STATUS_COMPLETED,
        Reservation::STATUS_CANCELLED,
    ];

    public function validateDraft(User $actor, array $input): void
    {
        Gate::forUser($actor)->authorize('create', Reservation::class);

        $validated = $this->validateCreateInput($input);
        $bookingDate = (string) $validated['booking_date'];
        $date = CarbonImmutable::createFromFormat('Y-m-d', $bookingDate)->startOfDay();
        $startAt = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$bookingDate} {$validated['start_time']}");
        $endAt = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$bookingDate} {$validated['end_time']}");
        $court = Court::query()->whereKey((int) $validated['court_id'])->first();

        if (! $court) {
            throw ValidationException::withMessages(['court_id' => 'Lapangan yang dipilih tidak ditemukan.']);
        }
        if (! $court->is_active) {
            throw ValidationException::withMessages(['court_id' => 'Lapangan sedang tidak aktif dan tidak dapat dipesan.']);
        }

        $this->ensureWithinOperatingHours($court, $date, $startAt, $endAt);

        if ($startAt->lte(CarbonImmutable::now('Asia/Jakarta'))) {
            throw ValidationException::withMessages(['start_time' => 'Jam mulai pemesanan sudah lewat dan tidak dapat dibooking.']);
        }
        if ($this->hasConflict(
            courtId: $court->id,
            bookingDate: $bookingDate,
            startAt: $startAt,
            endAt: $endAt,
        )) {
            throw ValidationException::withMessages(['start_time' => 'Jadwal pemesanan bentrok dengan pemesanan lain.']);
        }
    }

    public function completeExpiredReservations(): int
    {
        return Reservation::query()
            ->whereIn('status', [
                Reservation::STATUS_PENDING,
                Reservation::STATUS_CONFIRMED,
                Reservation::STATUS_PAID,
            ])
            ->where('end_at', '<=', CarbonImmutable::now('Asia/Jakarta'))
            ->update(['status' => Reservation::STATUS_COMPLETED]);
    }

    public function reschedule(Reservation $reservation, User $actor, array $input): Reservation
    {
        Gate::forUser($actor)->authorize('cancel', $reservation);

        if (! in_array($reservation->status, [
            Reservation::STATUS_PENDING,
            Reservation::STATUS_CONFIRMED,
            Reservation::STATUS_PAID,
        ], true)) {
            throw ValidationException::withMessages([
                'status' => 'Pemesanan dengan status ini tidak dapat dijadwalkan ulang.',
            ]);
        }

        if ($reservation->reschedule_used) {
            throw ValidationException::withMessages([
                'status' => 'Pemesanan ini sudah pernah diubah jadwalnya dan tidak dapat diubah lagi.',
            ]);
        }

        $validated = $this->validateCreateInput($input);
        $bookingDate = (string) $validated['booking_date'];
        $startAt = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$bookingDate} {$validated['start_time']}");
        $endAt = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$bookingDate} {$validated['end_time']}");

        return DB::transaction(function () use ($reservation, $validated, $bookingDate, $startAt, $endAt): Reservation {
            $court = Court::query()
                ->whereKey((int) $validated['court_id'])
                ->lockForUpdate()
                ->first();

            if (! $court) {
                throw ValidationException::withMessages(['court_id' => 'Lapangan yang dipilih tidak ditemukan.']);
            }
            if (! $court->is_active) {
                throw ValidationException::withMessages(['court_id' => 'Lapangan sedang tidak aktif.']);
            }

            $date = CarbonImmutable::createFromFormat('Y-m-d', $bookingDate)->startOfDay();
            $this->ensureWithinOperatingHours($court, $date, $startAt, $endAt);

            if ($startAt->lte(CarbonImmutable::now('Asia/Jakarta'))) {
                throw ValidationException::withMessages(['start_time' => 'Jadwal baru sudah lewat.']);
            }
            if ($this->hasConflict(
                courtId: $court->id,
                bookingDate: $bookingDate,
                startAt: $startAt,
                endAt: $endAt,
                exceptReservationId: $reservation->id,
                lockForUpdate: true,
            )) {
                throw ValidationException::withMessages(['start_time' => 'Jadwal baru bentrok dengan pemesanan lain.']);
            }

            $totalAmount = $this->calculateTotalAmount($startAt, $endAt, $court);
            $oldAmount = (int) round((float) ($reservation->payment?->amount ?? $reservation->total_amount));
            $difference = abs($totalAmount - $oldAmount);

            $reservation->update([
                'status' => Reservation::STATUS_RESCHEDULE_REQUESTED,
                'reschedule_previous_status' => $reservation->status,
                'reschedule_court_id' => $court->id,
                'reschedule_booking_date' => $bookingDate,
                'reschedule_start_at' => $startAt,
                'reschedule_end_at' => $endAt,
                'reschedule_refund_amount' => $totalAmount < $oldAmount ? $difference : null,
                'reschedule_additional_amount' => $totalAmount > $oldAmount ? $difference : null,
                'reschedule_additional_paid' => false,
                'reschedule_requested_at' => now(),
            ]);

            return $reservation->fresh(['court', 'payment']) ?? $reservation;
        });
    }

    /**
     * Create a new court reservation with server-side validation, operating-hour checks,
     * conflict detection, and row-level locking inside a database transaction.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function create(User $actor, array $input, ?int $forUserId = null): Reservation
    {
        Gate::forUser($actor)->authorize('create', Reservation::class);

        $validated = $this->validateCreateInput($input);
        $targetUserId = ($forUserId !== null && $actor->isAdmin()) ? $forUserId : $actor->id;

        $bookingDate = (string) $validated['booking_date'];
        $startTime = (string) $validated['start_time'];
        $endTime = (string) $validated['end_time'];

        $date = CarbonImmutable::createFromFormat('Y-m-d', $bookingDate)->startOfDay();
        $startAt = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$bookingDate} {$startTime}");
        $endAt = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$bookingDate} {$endTime}");

        return DB::transaction(function () use ($actor, $targetUserId, $validated, $date, $startAt, $endAt): Reservation {
            $court = Court::query()
                ->whereKey((int) $validated['court_id'])
                ->lockForUpdate()
                ->first();

            if (! $court) {
                throw ValidationException::withMessages([
                    'court_id' => 'Lapangan yang dipilih tidak ditemukan.',
                ]);
            }

            if (! $court->is_active) {
                throw ValidationException::withMessages([
                    'court_id' => 'Lapangan sedang tidak aktif dan tidak dapat dipesan.',
                ]);
            }

            $this->ensureWithinOperatingHours($court, $date, $startAt, $endAt);

            if ($startAt->lte(CarbonImmutable::now('Asia/Jakarta'))) {
                throw ValidationException::withMessages([
                    'start_time' => 'Jam mulai pemesanan sudah lewat dan tidak dapat dibooking.',
                ]);
            }

            $hasConflict = $this->hasConflict(
                courtId: $court->id,
                bookingDate: $date->toDateString(),
                startAt: $startAt,
                endAt: $endAt,
                lockForUpdate: true,
            );

            if ($hasConflict) {
                throw ValidationException::withMessages([
                    'start_time' => 'Jadwal bentrok dengan pemesanan yang sudah ada pada rentang waktu tersebut.',
                ]);
            }

            $durationMinutes = (int) $startAt->diffInMinutes($endAt);
            $totalAmount = $this->calculateTotalAmount($startAt, $endAt, $court);

            return Reservation::query()->create([
                'user_id' => $targetUserId,
                'court_id' => $court->id,
                'booking_date' => $date->toDateString(),
                'start_at' => $startAt,
                'end_at' => $endAt,
                'duration_minutes' => $durationMinutes,
                'subtotal' => $totalAmount,
                'total_amount' => $totalAmount,
                'player_count' => (int) ($validated['player_count'] ?? 4),
                'status' => Reservation::STATUS_PENDING,
                'source' => $actor->isAdmin() ? 'admin' : 'pelanggan',
                'notes' => $validated['notes'] ?? null,
            ]);
        });
    }

    public function calculateTotalAmount(CarbonImmutable $startAt, CarbonImmutable $endAt, ?Court $court = null): int
    {
        $regularRate = $court ? (int) $court->weekday_price : (int) config('padel.rates.regular');
        $busyRate = $court ? $court->weekendPrice() : (int) config('padel.rates.busy');
        $total = 0;
        $cursor = $startAt;

        while ($cursor->lt($endAt)) {
            $segmentEnd = $cursor->addHour()->min($endAt);
            $minutes = (int) $cursor->diffInMinutes($segmentEnd);
            $isWeekend = $cursor->isWeekend();
            $rate = $isWeekend ? $busyRate : $regularRate;
            $total += (int) round($rate * ($minutes / 60));
            $cursor = $segmentEnd;
        }

        return $total;
    }

    /**
     * Cancel an existing reservation (customer can cancel own; admin can cancel any).
     *
     * @throws ValidationException
     */
    public function cancel(Reservation $reservation, User $actor, ?string $reason = null): Reservation
    {
        Gate::forUser($actor)->authorize('cancel', $reservation);

        return DB::transaction(function () use ($reservation, $actor, $reason): Reservation {
            $locked = Reservation::query()
                ->whereKey($reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $actor->isAdmin() && ! in_array($locked->status, [Reservation::STATUS_PENDING, Reservation::STATUS_CONFIRMED], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Pemesanan tidak dapat diajukan pembatalan pada status saat ini.',
                ]);
            }

            $newStatus = $actor->isAdmin() ? Reservation::STATUS_CANCELLED : Reservation::STATUS_CANCELLATION_REQUESTED;

            if ($actor->isAdmin() && in_array($locked->status, [Reservation::STATUS_CANCELLED, Reservation::STATUS_COMPLETED], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Pemesanan sudah pada status final dan tidak dapat dibatalkan.',
                ]);
            }

            $notes = $locked->notes;
            if ($reason !== null && trim($reason) !== '') {
                $cleanReason = trim($reason);
                $notes = $notes ? "{$notes}\nAlasan pembatalan: {$cleanReason}" : "Alasan pembatalan: {$cleanReason}";
            }

            $payload = [
                'status' => $newStatus,
                'notes' => $notes,
            ];
            if ($actor->isAdmin()) {
                $payload['cancelled_at'] = now();
            }

            $updated = Reservation::query()
                ->whereKey($locked->id)
                ->where('status', $locked->status)
                ->update($payload);

            if ($updated !== 1) {
                throw ValidationException::withMessages([
                    'status' => 'Pemesanan sudah diproses atau statusnya berubah. Muat ulang halaman.',
                ]);
            }

            return $locked->fresh() ?? $locked;
        });
    }

    /**
     * Update reservation status by admin. Re-checks conflict when reactivating a cancelled/expired slot.
     *
     * @throws ValidationException
     */
    public function updateStatus(Reservation $reservation, string $newStatus, User $actor): Reservation
    {
        Gate::forUser($actor)->authorize('updateStatus', $reservation);

        Validator::make(
            ['status' => $newStatus],
            ['status' => ['required', 'string', Rule::in(self::ADMIN_ALLOWED_STATUSES)]],
            [
                'status.required' => 'Status pemesanan wajib dipilih.',
                'status.in' => 'Status pemesanan tidak valid.',
            ],
        )->validate();

        return DB::transaction(function () use ($reservation, $newStatus): Reservation {
            $locked = Reservation::query()
                ->whereKey($reservation->id)
                ->lockForUpdate()
                ->firstOrFail();

            $allowed = match ($locked->status) {
                Reservation::STATUS_PENDING => [Reservation::STATUS_CONFIRMED, Reservation::STATUS_CANCELLED],
                Reservation::STATUS_CONFIRMED => [Reservation::STATUS_COMPLETED],
                default => [],
            };

            if (! in_array($newStatus, $allowed, true)) {
                throw ValidationException::withMessages([
                    'status' => 'Transisi status tidak valid dari status '.($locked->statusLabel()).'.',
                ]);
            }

            if ($locked->status === Reservation::STATUS_PENDING && $newStatus === Reservation::STATUS_CONFIRMED) {
                $court = Court::query()->whereKey($locked->court_id)->lockForUpdate()->first();
                if (! $court || ! $court->is_active) {
                    throw ValidationException::withMessages([
                        'status' => 'Tidak dapat mengonfirmasi pemesanan karena lapangan tidak aktif.',
                    ]);
                }

                if ($this->hasConflict(
                    courtId: $locked->court_id,
                    bookingDate: CarbonImmutable::parse($locked->booking_date)->toDateString(),
                    startAt: CarbonImmutable::parse($locked->start_at),
                    endAt: CarbonImmutable::parse($locked->end_at),
                    exceptReservationId: $locked->id,
                    lockForUpdate: true,
                )) {
                    throw ValidationException::withMessages([
                        'status' => 'Tidak dapat mengonfirmasi karena jadwal sudah terisi pemesanan lain.',
                    ]);
                }
            }

            $payload = ['status' => $newStatus];

            if ($newStatus === Reservation::STATUS_CONFIRMED && $locked->confirmed_at === null) {
                $payload['confirmed_at'] = now();
            }

            if ($newStatus === Reservation::STATUS_CANCELLED) {
                $payload['cancelled_at'] = now();
            }

            $updated = Reservation::query()
                ->whereKey($locked->id)
                ->where('status', $locked->status)
                ->update($payload);

            if ($updated !== 1) {
                throw ValidationException::withMessages([
                    'status' => 'Pemesanan sudah diproses atau statusnya berubah. Muat ulang halaman.',
                ]);
            }

            return $locked->fresh() ?? $locked;
        });
    }

    /**
     * Check whether a candidate time range overlaps with any active/blocking reservation
     * on the same court and date:
     * new_start < existing_end AND new_end > existing_start (cancelled & expired are ignored).
     */
    public function hasConflict(
        int $courtId,
        string $bookingDate,
        CarbonImmutable $startAt,
        CarbonImmutable $endAt,
        ?int $exceptReservationId = null,
        bool $lockForUpdate = false,
    ): bool {
        $query = Reservation::query()
            ->where('court_id', $courtId)
            ->whereDate('booking_date', $bookingDate)
            ->blockingSchedule()
            ->where('start_at', '<', $endAt)
            ->where('end_at', '>', $startAt)
            ->when($exceptReservationId !== null, fn ($q) => $q->whereKeyNot($exceptReservationId));

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->exists();
    }

    /**
     * Retrieve court operating hour and active reservations for a specific date.
     *
     * @return array{
     *     court: Court,
     *     operating_hour: CourtOperatingHour|null,
     *     reservations: Collection<int, Reservation>
     * }
     */
    public function getScheduleForCourtAndDate(int $courtId, string $bookingDate): array
    {
        $court = Court::query()->findOrFail($courtId);
        $date = CarbonImmutable::parse($bookingDate);

        $operatingHour = CourtOperatingHour::query()
            ->where('court_id', $court->id)
            ->where('day_of_week', $date->dayOfWeek)
            ->first();

        $reservations = Reservation::query()
            ->where('court_id', $court->id)
            ->whereDate('booking_date', $date->toDateString())
            ->blockingSchedule()
            ->orderBy('start_at')
            ->get();

        return [
            'court' => $court,
            'operating_hour' => $operatingHour,
            'reservations' => $reservations,
        ];
    }

    /**
     * Validate and normalize reservation creation input.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function validateCreateInput(array $input): array
    {
        $normalized = $input;
        foreach (['start_time', 'end_time'] as $timeField) {
            if (isset($normalized[$timeField]) && is_string($normalized[$timeField])) {
                $trimmed = trim($normalized[$timeField]);
                if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $trimmed) === 1) {
                    $normalized[$timeField] = substr($trimmed, 0, 5);
                } else {
                    $normalized[$timeField] = $trimmed;
                }
            }
        }

        $today = CarbonImmutable::today()->toDateString();

        return Validator::make(
            $normalized,
            [
                'court_id' => ['required', 'integer', 'exists:courts,id'],
                'booking_date' => ['required', 'date_format:Y-m-d', "after_or_equal:{$today}"],
                'start_time' => ['required', 'date_format:H:i'],
                'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
                'player_count' => ['nullable', 'integer', 'min:1', 'max:8'],
                'notes' => ['nullable', 'string', 'max:500'],
            ],
            [
                'court_id.required' => 'Lapangan wajib dipilih.',
                'court_id.integer' => 'Pilihan lapangan tidak valid.',
                'court_id.exists' => 'Lapangan yang dipilih tidak ditemukan.',
                'booking_date.required' => 'Tanggal pemesanan wajib diisi.',
                'booking_date.date_format' => 'Format tanggal pemesanan tidak valid (YYYY-MM-DD).',
                'booking_date.after_or_equal' => 'Tanggal pemesanan harus hari ini atau setelahnya.',
                'start_time.required' => 'Jam mulai wajib diisi.',
                'start_time.date_format' => 'Format jam mulai harus JJ:MM (contoh 10:00).',
                'end_time.required' => 'Jam selesai wajib diisi.',
                'end_time.date_format' => 'Format jam selesai harus JJ:MM (contoh 11:00).',
                'end_time.after' => 'Jam selesai harus setelah jam mulai.',
                'player_count.integer' => 'Jumlah pemain harus berupa angka.',
                'player_count.min' => 'Jumlah pemain minimal 1 orang.',
                'player_count.max' => 'Jumlah pemain maksimal 8 orang.',
                'notes.max' => 'Catatan maksimal 500 karakter.',
            ],
        )->validate();
    }

    /**
     * Ensure the reservation window fits inside the court's operating hours for that day.
     *
     * @throws ValidationException
     */
    private function ensureWithinOperatingHours(
        Court $court,
        CarbonImmutable $date,
        CarbonImmutable $startAt,
        CarbonImmutable $endAt,
    ): void {
        $operatingHour = CourtOperatingHour::query()
            ->where('court_id', $court->id)
            ->where('day_of_week', $date->dayOfWeek)
            ->first();

        if (! $operatingHour || $operatingHour->is_closed) {
            throw ValidationException::withMessages([
                'booking_date' => 'Lapangan tutup pada hari yang dipilih.',
            ]);
        }

        $dateString = $date->toDateString();
        $openAt = CarbonImmutable::parse("{$dateString} {$operatingHour->open_time}");
        $closeAt = CarbonImmutable::parse("{$dateString} {$operatingHour->close_time}");

        if ($startAt->lt($openAt) || $endAt->gt($closeAt)) {
            throw ValidationException::withMessages([
                'start_time' => sprintf(
                    'Jam pemesanan harus berada dalam jam operasional lapangan (%s–%s).',
                    $openAt->format('H:i'),
                    $closeAt->format('H:i'),
                ),
            ]);
        }
    }
}
