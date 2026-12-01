<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// Private per-user channel (live notifications later).
Broadcast::channel('App.Models.User.{id}', function (User $user, int $id) {
    return $user->id === $id;
});
