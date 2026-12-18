<?php

namespace App\Policies;

use App\Models\Court;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class CourtPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Court $court): bool
    {
        return true;
    }

    public function create(User $user): Response
    {
        return $user->isAdmin()
            ? Response::allow()
            : Response::deny('Hanya admin yang dapat menambah data lapangan.');
    }

    public function update(User $user, Court $court): Response
    {
        return $user->isAdmin()
            ? Response::allow()
            : Response::deny('Hanya admin yang dapat mengubah data lapangan.');
    }

    public function delete(User $user, Court $court): Response
    {
        return $user->isAdmin()
            ? Response::allow()
            : Response::deny('Hanya admin yang dapat menonaktifkan data lapangan.');
    }
}
