<?php

namespace App\Http\Controllers;

use App\Http\Resources\SmsMessageResource;
use App\Models\SmsMessage;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Read-only log of SMS messages for the current provider.
 *
 * Route: GET /api/sms
 * Middleware: auth:sanctum + tenant (provider-scoped).
 *
 * The BelongsToProvider global scope ensures the query is automatically
 * filtered to the authenticated user's provider. The policy gate adds an
 * explicit role check as defense-in-depth.
 *
 * Supports optional query parameters for filtering:
 *   ?status=sent|failed|pending
 *   ?dlr_status=DeliveredToTerminal|...
 */
class SmsMessageController extends Controller
{
    /**
     * List SMS messages for the current provider (paginated).
     */
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', SmsMessage::class);

        $messages = SmsMessage::query()
            ->when(request('status'), fn ($q, $v) => $q->where('status', $v))
            ->when(request('dlr_status'), fn ($q, $v) => $q->where('dlr_status', $v))
            ->latest()
            ->paginate(50);

        return SmsMessageResource::collection($messages);
    }
}
