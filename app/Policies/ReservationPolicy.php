<?php

namespace App\Policies;

use App\Models\Reservation;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ReservationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'pelanggan']);
    }

    public function view(User $user, Reservation $reservation): Response
    {
        if ($user->isAdmin() || $reservation->user_id === $user->id) {
            return Response::allow();
        }

        return Response::deny('Anda tidak memiliki izin untuk melihat pemesanan ini.');
    }

    public function create(User $user): Response
    {
        if ($user->hasAnyRole(['admin', 'pelanggan'])) {
            return Response::allow();
        }

        return Response::deny('Akun Anda tidak memiliki akses untuk membuat pemesanan.');
    }

    public function cancel(User $user, Reservation $reservation): Response
    {
        if ($user->isPelanggan() && $reservation->user_id === $user->id) {
            return Response::allow();
        }

        return Response::deny('Anda tidak memiliki izin untuk membatalkan pemesanan ini.');
    }

    public function updateStatus(User $user, Reservation $reservation): Response
    {
        if ($user->isAdmin()) {
            return Response::allow();
        }

        return Response::deny('Hanya admin yang dapat mengubah status pemesanan.');
    }
}
