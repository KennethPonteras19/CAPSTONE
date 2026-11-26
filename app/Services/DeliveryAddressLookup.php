<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class DeliveryAddressLookup
{
    public function suggest(string $query): array
    {
        $endpoint = config('customer.address_lookup_url');
        $query = Str::squish($query);
        $cacheKey = 'customer-address:'.hash('sha256', $endpoint.'|'.Str::lower($query));

        return Cache::remember($cacheKey, now()->addMinutes(10), function () use ($endpoint, $query) {
            $response = Http::acceptJson()
                ->withUserAgent('TMTA Hardware Checkout')
                ->connectTimeout(2)->timeout(4)
                ->get($endpoint, [
                    'q' => $query,
                    'countrycode' => 'PH',
                    'lat' => 14.22,
                    'lon' => 120.97,
                    'limit' => 8,
                ])->throw();

            return collect($response->json('features', []))
                ->pluck('properties')
                ->filter(fn ($properties) => is_array($properties) && ($properties['countrycode'] ?? null) === 'PH')
                ->map($this->formatAddress(...))
                ->filter()
                ->unique(fn (string $address) => Str::lower($address))
                ->take(6)->values()->all();
        });
    }

    private function formatAddress(array $properties): string
    {
        $name = trim($properties['name'] ?? '');
        $number = trim($properties['housenumber'] ?? '');
        $street = trim($properties['street'] ?? '');
        $streetAddress = $street ? trim($number.' '.$street) : '';
        $parts = [
            $name === $street || $name === $number ? '' : $name,
            $streetAddress,
            $properties['locality'] ?? '',
            $properties['district'] ?? '',
            $properties['city'] ?? '',
            $properties['county'] ?? '',
            $properties['state'] ?? '',
            $properties['postcode'] ?? '',
        ];

        return collect($parts)->map(fn ($part) => trim($part))->filter()
            ->unique(fn (string $part) => Str::lower($part))->implode(', ');
    }
}
