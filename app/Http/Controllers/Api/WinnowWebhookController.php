<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\WinnowWebhookRequest;
use App\Services\Winnow\WinnowWebhookProcessor;
use Illuminate\Http\JsonResponse;

class WinnowWebhookController extends Controller
{
    public function __invoke(
        WinnowWebhookRequest $request,
        WinnowWebhookProcessor $processor,
    ): JsonResponse {
        $processor->process(
            payload: $request->toPayload(),
            deliveryId: $request->header('X-Winnow-Delivery'),
            eventHeader: $request->header('X-Winnow-Event'),
        );

        return response()->json(['received' => true]);
    }
}
