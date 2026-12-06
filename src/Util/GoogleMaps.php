<?php

namespace App\Util;

use Cake\Core\Configure;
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
}
