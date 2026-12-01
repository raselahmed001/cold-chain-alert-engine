<?php

namespace App\Http\Requests;

use App\Models\Sensor;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreReadingRequest extends FormRequest
{
    private const ISO_8601 = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,6})?(Z|[+-]\d{2}:\d{2})$/';

    private ?int $sensorKey = null;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $latest = now()->addMinutes(config('coldchain.readings.future_tolerance_minutes'));

        return [
            'sensor_id' => ['required', 'string', 'max:100'],
            'value' => ['required', 'numeric', 'between:-1000000,1000000'],
            'timestamp' => [
                'bail', 'required', 'string', 'regex:'.self::ISO_8601, 'date',
                'after:2000-01-01', 'before_or_equal:'.$latest->toIso8601String(),
            ],
        ];
    }

    /**
     * The sensor must belong to the tenant of the API key (tenant scope applies).
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('sensor_id')) {
                return;
            }

            $this->sensorKey = Sensor::query()->where('external_id', $this->string('sensor_id'))->value('id');

            if ($this->sensorKey === null) {
                $validator->errors()->add('sensor_id', 'The selected sensor_id is invalid.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'timestamp.regex' => 'The timestamp must be ISO 8601 with a time zone, e.g. 2026-11-26T19:05:00Z.',
            'timestamp.before_or_equal' => 'The timestamp is too far in the future.',
        ];
    }

    public function sensorKey(): int
    {
        return $this->sensorKey;
    }

    /**
     * Normalised to UTC with one-second precision, the resolution used to detect duplicates.
     */
    public function recordedAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->validated('timestamp'))->utc()->startOfSecond();
    }
}
