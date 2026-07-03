<?php

use App\Models\Parcel;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Private live-GPS channel for a parcel: parcel.{id}
|
| Live rider location is sensitive, so this channel is authorized ONLY when:
|   1. the authenticated user belongs to the SAME provider (tenant) as the
|      parcel, and
|   2. the parcel is currently live-trackable (out_for_delivery).
|
| The anonymous public tracker never reaches this — it uses the rate-limited
| HTTP poll endpoint (track/{code}/location) instead.
|
*/

Broadcast::channel('parcel.{id}', function (User $user, int $id): bool {
    // withoutGlobalScopes: broadcast auth has no resolved tenant context, so we
    // compare provider ids explicitly rather than relying on the tenant scope.
    $parcel = Parcel::withoutGlobalScopes()->find($id);

    if ($parcel === null) {
        return false;
    }

    return $parcel->provider_id === $user->provider_id
        && $parcel->isLiveTrackable();
});
