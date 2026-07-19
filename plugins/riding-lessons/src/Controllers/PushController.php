<?php

namespace Plugins\RidingLessons\Controllers;

use App\Domains\Organizations\Services\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Plugins\RidingLessons\Services\PushService;

class PushController extends Controller
{
    public function subscribe(Request $request, CurrentOrganization $currentOrg, PushService $push): JsonResponse
    {
        $validated = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000', 'url'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'contentEncoding' => ['sometimes', 'string', 'max:20'],
        ]);

        $push->subscribe($currentOrg->id(), $request->user()->id, $validated);

        return response()->json(['subscribed' => true], 201);
    }

    public function unsubscribe(Request $request, PushService $push): JsonResponse
    {
        $validated = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000'],
        ]);

        $push->unsubscribe($validated['endpoint']);

        return response()->json(['subscribed' => false]);
    }
}
