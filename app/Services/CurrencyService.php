<?php

namespace App\Services;

use App\Models\Country;
use App\Models\Setting;

class CurrencyService
{
    public const CODES = ['USD', 'INR', 'MYR', 'THB', 'EUR', 'GBP', 'SGD', 'AED', 'AUD'];

    /**
     * Direct base currencies configured per country/region in Admin Settings.
     */
    public const BASE_CURRENCIES = ['THB', 'MYR', 'INR', 'USD'];

    public const BASE_METADATA = [
        'THB' => ['flag' => '🇹🇭', 'country' => 'Thailand', 'label' => 'Thailand Base (THB ฿)'],
        'MYR' => ['flag' => '🇲🇾', 'country' => 'Malaysia', 'label' => 'Malaysia Base (MYR RM)'],
        'INR' => ['flag' => '🇮🇳', 'country' => 'India',    'label' => 'India Base (INR ₹)'],
        'USD' => ['flag' => '💵',  'country' => 'Global',   'label' => 'Global Base (USD $)'],
    ];

    public const SUPPORTED_CURRENCIES = [
        ['code' => 'USD', 'symbol' => '$',   'name' => 'US Dollar',         'priority' => true],
        ['code' => 'INR', 'symbol' => '₹',   'name' => 'Indian Rupee',      'priority' => true],
        ['code' => 'MYR', 'symbol' => 'RM',  'name' => 'Malaysian Ringgit', 'priority' => true],
        ['code' => 'THB', 'symbol' => '฿',   'name' => 'Thai Baht',         'priority' => true],
        ['code' => 'EUR', 'symbol' => '€',   'name' => 'Euro',              'priority' => false],
        ['code' => 'GBP', 'symbol' => '£',   'name' => 'British Pound',     'priority' => false],
        ['code' => 'SGD', 'symbol' => 'S$',  'name' => 'Singapore Dollar',  'priority' => false],
        ['code' => 'AED', 'symbol' => 'AED', 'name' => 'UAE Dirham',        'priority' => false],
        ['code' => 'AUD', 'symbol' => 'A$',  'name' => 'Australian Dollar', 'priority' => false],
    ];

    // Rates are expressed as: 1 USD = <rate> <currency>
    public const DEFAULT_RATES = [
        'USD' => 1.0,
        'INR' => 84.0,
        'MYR' => 4.45,
        'THB' => 34.5,
        'EUR' => 0.92,
        'GBP' => 0.79,
        'SGD' => 1.34,
        'AED' => 3.67,
        'AUD' => 1.53,
    ];

    public const SETTINGS_KEY = 'currency_rates';
    public const MATRIX_SETTINGS_KEY = 'currency_rates_matrix';

    public static function isSupported(?string $code): bool
    {
        if (!$code) {
            return false;
        }
        return in_array(strtoupper(trim($code)), self::CODES, true);
    }

    public static function isBaseCurrency(?string $code): bool
    {
        if (!$code) {
            return false;
        }
        return in_array(strtoupper(trim($code)), self::BASE_CURRENCIES, true);
    }

    public static function normalizeCode(?string $code, string $fallback = 'USD'): string
    {
        $upper = strtoupper(trim((string) $code));
        if ($upper !== '' && in_array($upper, self::CODES, true)) {
            return $upper;
        }
        return $fallback;
    }

    public static function symbolFor(string $code): string
    {
        $upper = self::normalizeCode($code, 'USD');
        foreach (self::SUPPORTED_CURRENCIES as $meta) {
            if ($meta['code'] === $upper) {
                return $meta['symbol'];
            }
        }
        return '$';
    }

    public static function defaultForCountry(?string $countryNameOrSlug, ?string $explicitCurrency = null): string
    {
        if ($explicitCurrency !== null && trim($explicitCurrency) !== '' && self::isSupported($explicitCurrency)) {
            return self::normalizeCode($explicitCurrency, 'USD');
        }

        $key = strtolower(trim((string) $countryNameOrSlug));
        if (str_contains($key, 'thailand')) {
            return 'THB';
        }
        if (str_contains($key, 'malaysia')) {
            return 'MYR';
        }
        if (str_contains($key, 'india')) {
            return 'INR';
        }

        return 'USD';
    }

    public static function resolveCurrencyForCountryId(?int $countryId, ?string $explicitCurrency = null): string
    {
        $trimmed = trim((string) $explicitCurrency);
        if ($trimmed !== '') {
            return strtoupper($trimmed);
        }

        if ($countryId) {
            $country = Country::find($countryId);
            if ($country) {
                return self::defaultForCountry(
                    $country->name ?: $country->slug,
                    $country->currency ?: $country->currency_code
                );
            }
        }

        return 'USD';
    }

    protected static function roundRate(float $val): float
    {
        if (!is_finite($val) || $val <= 0) {
            return 1.0;
        }
        return (float) sprintf('%.6g', $val);
    }

    public static function buildMatrixFromUsdRates(array $usdRates = self::DEFAULT_RATES): array
    {
        $matrix = [];
        foreach (self::BASE_CURRENCIES as $base) {
            $matrix[$base] = [];
            $basePerUsd = (float) ($usdRates[$base] ?? self::DEFAULT_RATES[$base] ?? 1.0);
            if ($basePerUsd <= 0) {
                $basePerUsd = 1.0;
            }
            foreach (self::CODES as $target) {
                if ($target === $base) {
                    $matrix[$base][$target] = 1.0;
                } else {
                    $targetPerUsd = (float) ($usdRates[$target] ?? self::DEFAULT_RATES[$target] ?? 1.0);
                    $matrix[$base][$target] = self::roundRate($targetPerUsd / $basePerUsd);
                }
            }
        }
        return $matrix;
    }

    public static function defaultMatrix(): array
    {
        return self::buildMatrixFromUsdRates(self::DEFAULT_RATES);
    }

    public static function normalizeMatrix(array $input = [], ?array $fallbackMatrix = null): array
    {
        $defaults = $fallbackMatrix ?? self::defaultMatrix();
        $upperInput = [];
        foreach ($input as $baseKey => $row) {
            if (!is_array($row)) {
                continue;
            }
            $baseCode = strtoupper(trim((string) $baseKey));
            $upperInput[$baseCode] = [];
            foreach ($row as $targetKey => $val) {
                $upperInput[$baseCode][strtoupper(trim((string) $targetKey))] = $val;
            }
        }

        $normalized = [];
        foreach (self::BASE_CURRENCIES as $base) {
            $defaultRow = $defaults[$base] ?? [];
            $srcRow = $upperInput[$base] ?? [];
            $normalized[$base] = [];

            foreach (self::CODES as $target) {
                if ($target === $base) {
                    $normalized[$base][$target] = 1.0;
                    continue;
                }

                $rawVal = $srcRow[$target] ?? null;
                if (is_numeric($rawVal) && (float) $rawVal > 0) {
                    $normalized[$base][$target] = round((float) $rawVal, 8);
                } else {
                    $normalized[$base][$target] = (float) ($defaultRow[$target] ?? 1.0);
                }
            }
        }

        return $normalized;
    }

    public static function getRates(): array
    {
        $rates = self::DEFAULT_RATES;

        try {
            $raw = Setting::get(self::SETTINGS_KEY);
            if ($raw) {
                $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);
                if (is_array($decoded)) {
                    foreach (self::CODES as $code) {
                        if ($code === 'USD') {
                            continue;
                        }
                        if (isset($decoded[$code]) && is_numeric($decoded[$code]) && (float) $decoded[$code] > 0) {
                            $rates[$code] = (float) $decoded[$code];
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            // Fall back to defaults if settings table is not yet migrated
        }

        $rates['USD'] = 1.0;
        return $rates;
    }

    public static function getMatrix(): array
    {
        try {
            $raw = Setting::get(self::MATRIX_SETTINGS_KEY);
            if ($raw) {
                $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);
                if (is_array($decoded) && self::isMatrix($decoded)) {
                    return self::normalizeMatrix($decoded);
                }
            }
        } catch (\Throwable $e) {
            // Fall back to USD-derived matrix if settings table is not yet migrated
        }

        return self::buildMatrixFromUsdRates(self::getRates());
    }

    public static function saveRates(array $inputRates): array
    {
        $normalized = self::getRates();

        foreach (self::CODES as $code) {
            if ($code === 'USD') {
                $normalized['USD'] = 1.0;
                continue;
            }
            if (array_key_exists($code, $inputRates) && is_numeric($inputRates[$code]) && (float) $inputRates[$code] > 0) {
                $normalized[$code] = round((float) $inputRates[$code], 8);
            }
        }

        Setting::set(self::SETTINGS_KEY, $normalized, 'currency');

        // Keep USD row in the country matrix synchronized
        $matrix = self::getMatrix();
        $matrix['USD'] = $normalized;
        Setting::set(self::MATRIX_SETTINGS_KEY, self::normalizeMatrix($matrix), 'currency');

        return $normalized;
    }

    public static function saveMatrix(array $inputMatrix): array
    {
        $current = self::getMatrix();
        $normalized = self::normalizeMatrix($inputMatrix, $current);

        Setting::set(self::MATRIX_SETTINGS_KEY, $normalized, 'currency');
        Setting::set(self::SETTINGS_KEY, $normalized['USD'], 'currency');

        return $normalized;
    }

    public static function resetRates(): array
    {
        $defaults = self::DEFAULT_RATES;
        Setting::set(self::SETTINGS_KEY, $defaults, 'currency');
        Setting::set(self::MATRIX_SETTINGS_KEY, self::defaultMatrix(), 'currency');
        return $defaults;
    }

    public static function resetMatrix(): array
    {
        $matrix = self::defaultMatrix();
        Setting::set(self::SETTINGS_KEY, self::DEFAULT_RATES, 'currency');
        Setting::set(self::MATRIX_SETTINGS_KEY, $matrix, 'currency');
        return $matrix;
    }

    protected static function isMatrix(array $data): bool
    {
        foreach ($data as $key => $val) {
            if (is_array($val) && self::isBaseCurrency((string) $key)) {
                return true;
            }
        }
        return false;
    }

    public static function rateFor(string $code, ?array $matrixOrRates = null): float
    {
        $data = $matrixOrRates ?? self::getMatrix();
        $upper = self::normalizeCode($code, 'USD');

        if (self::isMatrix($data)) {
            $rate = $data['USD'][$upper] ?? self::DEFAULT_RATES[$upper] ?? 1.0;
        } else {
            $rate = $data[$upper] ?? self::DEFAULT_RATES[$upper] ?? 1.0;
        }

        return $rate > 0 ? (float) $rate : 1.0;
    }

    public static function directRate(string $from = 'USD', string $to = 'USD', ?array $matrixOrRates = null): float
    {
        $fromCode = self::normalizeCode($from, 'USD');
        $toCode = self::normalizeCode($to, 'USD');

        if ($fromCode === $toCode) {
            return 1.0;
        }

        $data = $matrixOrRates ?? self::getMatrix();

        if (self::isMatrix($data)) {
            if (!empty($data[$fromCode][$toCode]) && (float) $data[$fromCode][$toCode] > 0) {
                return (float) $data[$fromCode][$toCode];
            }
            $fromPerUsd = (float) ($data['USD'][$fromCode] ?? self::DEFAULT_RATES[$fromCode] ?? 1.0);
            $toPerUsd = (float) ($data['USD'][$toCode] ?? self::DEFAULT_RATES[$toCode] ?? 1.0);
            return $fromPerUsd > 0 ? ($toPerUsd / $fromPerUsd) : 1.0;
        }

        $fromPerUsd = (float) ($data[$fromCode] ?? self::DEFAULT_RATES[$fromCode] ?? 1.0);
        $toPerUsd = (float) ($data[$toCode] ?? self::DEFAULT_RATES[$toCode] ?? 1.0);
        return $fromPerUsd > 0 ? ($toPerUsd / $fromPerUsd) : 1.0;
    }

    public static function convert(float $amount, string $from = 'USD', string $to = 'USD', ?array $matrixOrRates = null): float
    {
        $fromCode = self::normalizeCode($from, 'USD');
        $toCode = self::normalizeCode($to, 'USD');

        if ($fromCode === $toCode) {
            return $amount;
        }

        $rate = self::directRate($fromCode, $toCode, $matrixOrRates);
        $converted = $amount * $rate;

        if ($toCode === 'INR' || $toCode === 'THB') {
            return (float) round($converted);
        }

        return round($converted, 2);
    }

    public static function toUsd(float $amount, string $from = 'USD', ?array $matrixOrRates = null): float
    {
        $fromCode = self::normalizeCode($from, 'USD');
        if ($fromCode === 'USD') {
            return round($amount, 2);
        }

        $rate = self::directRate($fromCode, 'USD', $matrixOrRates);
        return round($amount * $rate, 2);
    }

    public static function format(float $amount, string $currency = 'USD'): string
    {
        $code = self::normalizeCode($currency, 'USD');
        $symbol = self::symbolFor($code);

        $isWhole = abs($amount - round($amount)) < 0.005;
        $formatted = number_format($amount, $isWhole ? 0 : 2);

        return $code === 'AED' ? "{$formatted} AED" : "{$symbol}{$formatted}";
    }

    public static function currenciesWithRates(?array $matrixOrRates = null): array
    {
        $data = $matrixOrRates ?? self::getMatrix();
        $usdRates = self::isMatrix($data) ? ($data['USD'] ?? self::DEFAULT_RATES) : $data;

        return array_map(function (array $meta) use ($usdRates) {
            $meta['rate'] = (float) ($usdRates[$meta['code']] ?? 1.0);
            return $meta;
        }, self::SUPPORTED_CURRENCIES);
    }
}
