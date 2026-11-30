<?php

namespace App\Http\Controllers;

use App\Billing\CostCalculator;
use App\Billing\CreditWallet;
use App\Billing\InsufficientCredits;
use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Http\Requests\StoreGenerationRequest;
use App\Http\Resources\GenerationResource;
use App\Jobs\SubmitGeneration;
use App\Pixelforge\PixelforgeException;
use App\Pixelforge\PricingRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class GenerationController extends Controller
{
    private const int RECENT_LIMIT = 6;

    private const int PER_PAGE = 12;

    public function create(Request $request): Response
    {
        return Inertia::render('generations/Create', [
            'sizes' => array_map(fn (ImageSize $size) => [
                'value' => $size->value,
                'label' => $size->label(),
                'hint' => $size->dimensions(),
            ], ImageSize::cases()),
            'qualities' => array_map(fn (ImageQuality $quality) => ['value' => $quality->value, 'label' => $quality->label()], ImageQuality::cases()),
            'limits' => [
                'prompt_characters' => StoreGenerationRequest::MAX_PROMPT_CHARACTERS,
                'reference_images' => StoreGenerationRequest::MAX_REFERENCE_IMAGES,
            ],
            'markupPercent' => (int) config('billing.markup_percent'),
            'recentGenerations' => GenerationResource::collection(
                $request->user()->generations()->latest('id')->limit(self::RECENT_LIMIT)->get(),
            ),
        ]);
    }

    public function index(Request $request): Response
    {
        return Inertia::render('generations/Index', [
            'generations' => GenerationResource::collection(
                $request->user()->generations()->latest('id')->paginate(self::PER_PAGE),
            ),
        ]);
    }

    public function store(
        StoreGenerationRequest $request,
        PricingRepository $pricing,
        CostCalculator $calculator,
        CreditWallet $wallet,
    ): RedirectResponse {
        try {
            $estimate = $calculator->estimate(
                $pricing->current(),
                mb_strlen($request->prompt()),
                $request->quality(),
                $request->size(),
                count($request->referenceImages()),
            );
        } catch (PixelforgeException) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Pixelforge pricing is unavailable right now, so we can’t price this generation. Please try again shortly.']);

            return back();
        }

        $user = $request->user();

        try {
            // Creating the pending generation reserves its maximum cost from the user's credits.
            $generation = $wallet->reserve($user, $estimate->maximumCharge, fn () => $user->generations()->create([
                'status' => GenerationStatus::Pending,
                'prompt' => $request->prompt(),
                'size' => $request->size(),
                'quality' => $request->quality(),
                'reference_images' => $request->referenceImages(),
                'estimated_charge_nanos' => $estimate->typicalCharge,
                'max_charge_nanos' => $estimate->maximumCharge,
            ]));
        } catch (InsufficientCredits $e) {
            throw ValidationException::withMessages(['credits' => $e->getMessage()]);
        }

        SubmitGeneration::dispatch($generation);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Generation submitted.']);

        return to_route('generations.create');
    }
}
