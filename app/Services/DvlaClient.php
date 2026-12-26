<?php

namespace App\Services;

use App\Exceptions\DvlaException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Client for the DVLA Vehicle Enquiry Service. */
class DvlaClient
{
    /**
     * @return array{make: ?string, fuel_type: ?string, engine_capacity: ?int, first_registered_on: ?string}
     *
     * @throws DvlaException
     */
    public function lookup(string $registration): array
    {
        if (! config('services.dvla.key')) {
            throw new DvlaException('No DVLA API key is configured. Set DVLA_API_KEY.');
        }

        try {
            $response = Http::withHeaders(['x-api-key' => config('services.dvla.key')])
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(10)
                ->post(config('services.dvla.url'), ['registrationNumber' => $registration]);
        } catch (ConnectionException $e) {
            report($e);

            throw new DvlaException('Could not reach the DVLA. Please try again later.', previous: $e);
        }

        if ($response->failed()) {
            Log::warning('DVLA lookup failed', ['status' => $response->status(), 'body' => $response->body()]);

            throw new DvlaException(match ($response->status()) {
                400 => 'The DVLA did not recognise that as a valid registration.',
                404 => 'The DVLA has no vehicle with that registration.',
                401, 403 => 'The DVLA rejected the API key. Check DVLA_API_KEY.',
                429 => 'Too many DVLA lookups. Please wait a moment and try again.',
                default => 'The DVLA service is unavailable. Please try again later.',
            });
        }

        // Documented as a date but given as YYYY-MM, so only rely on the month.
        // Imported vehicles may only carry the DVLA registration month.
        $month = $response->json('monthOfFirstRegistration') ?? $response->json('monthOfFirstDvlaRegistration');

        return [
            'make' => $response->json('make'),
            'fuel_type' => $response->json('fuelType'),
            'engine_capacity' => $response->json('engineCapacity'),
            'first_registered_on' => $month ? substr($month, 0, 7).'-01' : null,
        ];
    }
}
