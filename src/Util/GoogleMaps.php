<?php

namespace App\Util;

use Cake\Core\Configure;
use Cake\Http\Client;
use Cake\Http\Exception\InternalErrorException;

class GoogleMaps
{
    public static function getApiKey(): string
    {
        $key = Configure::read('googleMapsApiKey');
        if (!$key) {
            throw new InternalErrorException('Google Maps API key is not configured.');
        }

        return $key;
    }

    public static function getNeighborhoodFromAddress(string $address): ?string
    {
        $apiKey = self::getApiKey();

        $address = trim($address);
        if (!$address) {
            return null;
        }

        if (!str_contains($address, 'Muncie')) {
            $address .= ', Muncie, IN, USA';
        }

        $url = 'https://maps.googleapis.com/maps/api/geocode/json?address=' . urlencode($address) . '&key=' . $apiKey;

        $response = file_get_contents($url);
        if ($response === false) {
            throw new InternalErrorException('Failed to fetch data from Google Maps API.');
        }

        $data = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new InternalErrorException('Failed to decode JSON response from Google Maps API.');
        }

        if (empty($data['results'])) {
            return null;
        }

        foreach ($data['results'][0]['address_components'] as $component) {
            if (in_array('neighborhood', $component['types'])) {
                return $component['long_name'];
            }
        }

        return null;
    }

    /**
     * Returns TRUE if the Geocoding API recognizes an address as a specific, complete address in Muncie, Indiana
     *
     * @param string $address
     * @return bool
     * @throws \Cake\Http\Exception\InternalErrorException If the API couldn't be reached or returned an error,
     *                                                     in which case nothing is known about the address
     */
    public static function isAddressMappable(string $address): bool
    {
        $response = new Client()->get(
            'https://maps.googleapis.com/maps/api/geocode/json',
            [
                'address' => trim($address),
                'components' => 'locality:Muncie|administrative_area:IN|country:US',
                'key' => self::getApiKey(),
            ],
            ['timeout' => 5]
        );
        $data = $response->getJson();
        $status = is_array($data) ? ($data['status'] ?? null) : null;
        if ($status === 'ZERO_RESULTS') {
            return false;
        }
        if ($status !== 'OK' || empty($data['results'][0])) {
            throw new InternalErrorException(sprintf(
                'Google Maps Geocoding API returned status %s (HTTP %d).',
                is_string($status)
                    ? $status
                    : print_r($status, true),
                $response->getStatusCode()
            ));
        }

        $result = $data['results'][0];

        // A partial match means that Google ignored part of the address, such as a street that doesn't exist
        if (!empty($result['partial_match'])) {
            return false;
        }

        $returnedTypes = (array)($result['types'] ?? []);

        /**
         * Geocoding result types that identify a specific address, as opposed to a street, city, or other broader area
         */
        $addressTypes = ['premise', 'street_address', 'subpremise'];

        return (bool)array_intersect($addressTypes, $returnedTypes);
    }
}
