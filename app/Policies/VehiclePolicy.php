<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Auth\Access\Response;

class VehiclePolicy
{
    public function manage(User $user, Vehicle $vehicle): Response
    {
        return $vehicle->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
