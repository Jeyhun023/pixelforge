<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * An inclusive range of UTC days. Defaults to the last 30 days; at most 92 days,
 * which is the longest range Pixelforge's usage report accepts.
 */
class SpendReportRequest extends FormRequest
{
    public const int DEFAULT_DAYS = 30;

    public const int MAX_DAYS = 92;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                [$from, $to] = $this->range();

                if ($from->diffInDays($to) + 1 > self::MAX_DAYS) {
                    $validator->errors()->add('from', 'The range can cover at most '.self::MAX_DAYS.' days.');
                }
            },
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function range(): array
    {
        $to = $this->filled('to')
            ? CarbonImmutable::createFromFormat('!Y-m-d', $this->string('to')->toString(), 'UTC')
            : CarbonImmutable::now('UTC')->startOfDay();

        $from = $this->filled('from')
            ? CarbonImmutable::createFromFormat('!Y-m-d', $this->string('from')->toString(), 'UTC')
            : $to->subDays(self::DEFAULT_DAYS - 1);

        return [$from, $to];
    }
}
