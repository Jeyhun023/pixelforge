<?php

namespace App\Http\Middleware;

use App\Pixelforge\WebhookSignature;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects webhook requests that weren't signed by Pixelforge with our key's secret.
 */
class VerifyPixelforgeSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('services.pixelforge.webhook_secret');

        if ($secret === '') {
            Log::error('PIXELFORGE_WEBHOOK_SECRET is not configured; rejecting webhook.');

            abort(500, 'Webhook secret not configured.');
        }

        $valid = WebhookSignature::verify(
            payload: $request->getContent(), // the raw body, before any JSON decoding
            header: $request->header('Pixelforge-Signature'),
            secret: $secret,
            toleranceSeconds: (int) config('services.pixelforge.webhook_tolerance'),
        );

        if (! $valid) {
            Log::warning('Rejected Pixelforge webhook with an invalid signature.', [
                'event_id' => $request->header('Pixelforge-Event-Id'),
                'ip' => $request->ip(),
            ]);

            abort(400, 'Invalid Pixelforge signature.');
        }

        return $next($request);
    }
}
