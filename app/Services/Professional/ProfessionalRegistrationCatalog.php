<?php

namespace App\Services\Professional;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ProfessionalRegistrationCatalog
{
    public const CITY_OTHER = 'Other';

    public const EXPERIENCE_OPTIONS = ['0-2', '2-4', '4-6', '6-8', '8-10', '10+'];

    /** @deprecated Use cities() */
    public const CITIES = [];

    /** @var array<string, string> */
    public const GST_STATES = [
        '01' => 'Jammu and Kashmir',
        '02' => 'Himachal Pradesh',
        '03' => 'Punjab',
        '04' => 'Chandigarh',
        '05' => 'Uttarakhand',
        '06' => 'Haryana',
        '07' => 'Delhi',
        '08' => 'Rajasthan',
        '09' => 'Uttar Pradesh',
        '10' => 'Bihar',
        '11' => 'Sikkim',
        '12' => 'Arunachal Pradesh',
        '13' => 'Nagaland',
        '14' => 'Manipur',
        '15' => 'Mizoram',
        '16' => 'Tripura',
        '17' => 'Meghalaya',
        '18' => 'Assam',
        '19' => 'West Bengal',
        '20' => 'Jharkhand',
        '21' => 'Odisha',
        '22' => 'Chhattisgarh',
        '23' => 'Madhya Pradesh',
        '24' => 'Gujarat',
        '25' => 'Daman and Diu',
        '26' => 'Dadra and Nagar Haveli',
        '27' => 'Maharashtra',
        '28' => 'Andhra Pradesh',
        '29' => 'Karnataka',
        '30' => 'Goa',
        '31' => 'Lakshadweep',
        '32' => 'Kerala',
        '33' => 'Tamil Nadu',
        '34' => 'Puducherry',
        '35' => 'Andaman and Nicobar Islands',
        '36' => 'Telangana',
        '37' => 'Andhra Pradesh (New)',
        '38' => 'Ladakh',
    ];

    /**
     * @return list<string>
     */
    public static function cities(): array
    {
        $configured = config('indian_cities', []);
        $cities = is_array($configured) ? $configured : [];
        $cities = array_values(array_unique(array_map('strval', $cities)));
        sort($cities, SORT_NATURAL | SORT_FLAG_CASE);

        if (! in_array(self::CITY_OTHER, $cities, true)) {
            $cities[] = self::CITY_OTHER;
        }

        return $cities;
    }

    public static function citySelectOptions(): array
    {
        return self::cities();
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public static function gstStateOptions(): array
    {
        $options = [];
        foreach (self::GST_STATES as $code => $name) {
            $options[] = ['code' => $code, 'name' => $name];
        }

        return $options;
    }

    public static function resolveCityFromRequest(Request $request): string
    {
        $selection = trim((string) $request->input('address', ''));
        if ($selection === self::CITY_OTHER) {
            $custom = trim((string) $request->input('custom_city', ''));
            if ($custom === '' || mb_strlen($custom) < 2 || mb_strlen($custom) > 100) {
                throw ValidationException::withMessages([
                    'custom_city' => ['Please enter your city name (2–100 characters).'],
                ]);
            }

            return $custom;
        }

        if ($selection === '' || ! in_array($selection, self::cities(), true)) {
            throw ValidationException::withMessages([
                'address' => ['Please select a valid city from the list.'],
            ]);
        }

        return $selection;
    }

    /**
     * @return array<int, string>
     */
    public static function cityValidationRules(): array
    {
        return ['required', 'string', 'max:500'];
    }
}