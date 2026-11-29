<?php

namespace App\Http\Controllers;

use App\Billing\CostCalculator;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Http\Requests\EstimateGenerationRequest;
use App\Pixelforge\PixelforgeException;
use App\Pixelforge\PricingRepository;
use Illuminate\Http\JsonResponse;

/**
 * Live price preview for the generate form. Uses the same calculator and
 * pricing as GenerationController::store, so the preview matches what's recorded.
 */
class GenerationEstimateController extends Controller
{
    public function __invoke(EstimateGenerationRequest $request, PricingRepository $pricing, CostCalculator $calculator): JsonResponse
    {
        try {
            $estimate = $calculator->estimate(
                $pricing->current(),
                $request->integer('characters'),
                $request->enum('quality', ImageQuality::class),
                $request->enum('size', ImageSize::class),
                $request->integer('reference_images'),
            );
        } catch (PixelforgeException) {
            return response()->json(['message' => 'Pricing is temporarily unavailable.'], 503);
        }

        return response()->json($estimate->toArray());
    }
}
