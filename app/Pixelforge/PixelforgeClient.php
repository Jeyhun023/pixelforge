<?php

namespace App\Pixelforge;

use App\Pixelforge\Data\GenerationSnapshot;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Thin wrapper around the Pixelforge REST API. It makes exactly one HTTP
 * attempt per call: retrying is the caller's decision (see SubmitGeneration).
 */
class PixelforgeClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly ?string $apiKey,
        private readonly int $timeout = 15,
    ) {}

    /**
     * POST /v1/generations. Safe to repeat with the same idempotency key.
     *
     * @param  array<string, mixed>  $parameters
     *
     * @throws PixelforgeException
     */
    public function createGeneration(array $parameters, string $idempotencyKey): GenerationSnapshot
    {
        $response = $this->send(fn (PendingRequest $request) => $request
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post('generations', $parameters));

        return GenerationSnapshot::fromArray($response->json());
    }

    /**
     * @throws PixelforgeException
     */
    public function getGeneration(string $id): GenerationSnapshot
    {
        $response = $this->send(fn (PendingRequest $request) => $request->get('generations/'.rawurlencode($id)));

        return GenerationSnapshot::fromArray($response->json());
    }

    /**
     * GET /v1/pricing (no authentication needed).
     *
     * @return array<string, mixed>
     *
     * @throws PixelforgeException
     */
    public function pricing(): array
    {
        return $this->send(fn (PendingRequest $request) => $request->get('pricing'))->json();
    }

    /**
     * GET /v1/usage: what Pixelforge billed this API key, per UTC day (inclusive range).
     *
     * @return array<string, mixed>
     *
     * @throws PixelforgeException
     */
    public function usage(string $startDate, string $endDate): array
    {
        return $this->send(fn (PendingRequest $request) => $request->get('usage', [
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]))->json();
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     *
     * @throws PixelforgeException
     */
    private function send(callable $call): Response
    {
        try {
            $response = $call($this->request());
        } catch (ConnectionException $e) {
            throw PixelforgeException::connectionFailed($e);
        }

        if ($response->failed()) {
            throw PixelforgeException::fromResponse($response);
        }

        return $response;
    }

    private function request(): PendingRequest
    {
        $request = Http::baseUrl(rtrim($this->baseUrl, '/').'/')
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout($this->timeout);

        return $this->apiKey ? $request->withToken($this->apiKey) : $request;
    }
}
