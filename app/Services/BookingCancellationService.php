<?php

namespace App\Services;

use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BookingCancellationService
{
    public function request(Reservation $reservation, User $actor, string $reason): Reservation
    {
        Gate::forUser($actor)->authorize('cancel', $reservation);

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['cancellation_reason' => 'Alasan pembatalan wajib diisi.']);
        }

        return DB::transaction(function () use ($reservation, $actor, $reason): Reservation {
            $locked = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();

            if ((int) $locked->user_id !== (int) $actor->id) {
                throw ValidationException::withMessages(['reservation' => 'Anda hanya dapat membatalkan pesanan milik sendiri.']);
            }

            if ($locked->status !== Reservation::STATUS_PAID) {
                throw ValidationException::withMessages(['status' => 'Hanya pesanan berstatus Lunas yang dapat diajukan pembatalannya.']);
            }

            $now = CarbonImmutable::now('Asia/Jakarta');
            $startAt = CarbonImmutable::parse($locked->start_at, 'Asia/Jakarta');
            $minimumHours = (int) config('booking.cancellation_min_hours', 24);

            if (($startAt->getTimestamp() - $now->getTimestamp()) < ($minimumHours * 3600)) {
                throw ValidationException::withMessages([
                    'start_at' => "Pengajuan pembatalan harus dilakukan minimal {$minimumHours} jam sebelum jadwal main.",
                ]);
            }

            $paidAmount = $locked->payment?->amount ?? $locked->total_amount;
            $refundPercent = (float) config('booking.cancellation_refund_percent', 75);
            $refundAmount = round(((float) $paidAmount * $refundPercent) / 100, 2);

            $updated = Reservation::query()
                ->whereKey($locked->id)
                ->where('status', Reservation::STATUS_PAID)
                ->update([
                    'status' => Reservation::STATUS_CANCELLATION_REQUESTED,
                    'cancellation_reason' => trim($reason),
                    'refund_amount' => $refundAmount,
                    'cancellation_rejection_reason' => null,
                    'cancellation_requested_at' => $now,
                    'cancellation_processed_at' => null,
                ]);

            if ($updated !== 1) {
                throw ValidationException::withMessages(['status' => 'Pesanan sudah diproses atau statusnya berubah. Muat ulang halaman.']);
            }

            return $locked->fresh() ?? $locked;
        });
    }

    public function approve(Reservation $reservation, User $actor): Reservation
    {
        Gate::forUser($actor)->authorize('updateStatus', $reservation);

        return DB::transaction(function () use ($reservation): Reservation {
            $locked = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== Reservation::STATUS_CANCELLATION_REQUESTED) {
                throw ValidationException::withMessages(['status' => 'Hanya pesanan Menunggu Pembatalan yang dapat disetujui.']);
            }

            $updated = Reservation::query()
                ->whereKey($locked->id)
                ->where('status', Reservation::STATUS_CANCELLATION_REQUESTED)
                ->update([
                    'status' => Reservation::STATUS_CANCELLED,
                    'cancelled_at' => CarbonImmutable::now('Asia/Jakarta'),
                    'cancellation_processed_at' => CarbonImmutable::now('Asia/Jakarta'),
                ]);

            if ($updated !== 1) {
                throw ValidationException::withMessages(['status' => 'Pesanan sudah diproses atau statusnya berubah. Muat ulang halaman.']);
            }

            return $locked->fresh() ?? $locked;
        });
    }

    public function reject(Reservation $reservation, User $actor, string $reason): Reservation
    {
        Gate::forUser($actor)->authorize('updateStatus', $reservation);

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['cancellation_rejection_reason' => 'Alasan penolakan wajib diisi.']);
        }

        return DB::transaction(function () use ($reservation, $reason): Reservation {
            $locked = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== Reservation::STATUS_CANCELLATION_REQUESTED) {
                throw ValidationException::withMessages(['status' => 'Hanya pesanan Menunggu Pembatalan yang dapat ditolak.']);
            }

            $updated = Reservation::query()
                ->whereKey($locked->id)
                ->where('status', Reservation::STATUS_CANCELLATION_REQUESTED)
                ->update([
                    'status' => Reservation::STATUS_PAID,
                    'cancellation_rejection_reason' => trim($reason),
                    'cancellation_processed_at' => CarbonImmutable::now('Asia/Jakarta'),
                ]);

            if ($updated !== 1) {
                throw ValidationException::withMessages(['status' => 'Pesanan sudah diproses atau statusnya berubah. Muat ulang halaman.']);
            }

            return $locked->fresh() ?? $locked;
        });
    }

    public function markRefundCompleted(Reservation $reservation, User $actor): Reservation
    {
        Gate::forUser($actor)->authorize('updateStatus', $reservation);

        return DB::transaction(function () use ($reservation): Reservation {
            $locked = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== Reservation::STATUS_CANCELLED) {
                throw ValidationException::withMessages(['status' => 'Refund hanya dapat ditandai selesai pada pesanan yang sudah dibatalkan.']);
            }

            $updated = Reservation::query()
                ->whereKey($locked->id)
                ->where('status', Reservation::STATUS_CANCELLED)
                ->update([
                    'status' => Reservation::STATUS_REFUND_COMPLETED,
                    'refund_completed' => true,
                    'refund_completed_at' => CarbonImmutable::now('Asia/Jakarta'),
                ]);

            if ($updated !== 1) {
                throw ValidationException::withMessages(['status' => 'Pesanan sudah diproses atau statusnya berubah. Muat ulang halaman.']);
            }

            return $locked->fresh() ?? $locked;
        });
    }
}
