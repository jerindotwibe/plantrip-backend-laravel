<?php

namespace App\Services;

use App\Models\Setting;

class CurrencyService
{
    public const CODES = ['USD', 'INR', 'MYR', 'THB', 'EUR', 'GBP', 'SGD', 'AED', 'AUD'];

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

    public static function isSupported(?string $code): bool
    {
        if (!$code) {
            return false;
        }
        return in_array(strtoupper(trim($code)), self::CODES, true);
    }

    public static function normalizeCode(?string $code, string $fallback = 'USD'): string
    {
        $upper = strtoupper(trim((string) $code));
        if ($upper !== '' && in_array($upper, self::CODES, true)) {
            return $upper;
        }
        return $fallback;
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

    public static function saveRates(array $inputRates): array
    {
        $normalized = self::getRates();

        foreach (self::CODES as $code) {
            if ($code === 'USD') {
                $normalized['USD'] = 1.0;
                continue;
            }
            if (array_key_exists($code, $inputRates) && is_numeric($inputRates[$code]) && (float) $inputRates[$code] > 0) {
                $normalized[$code] = round((float) $inputRates[$code], 6);
            }
        }

        Setting::set(self::SETTINGS_KEY, $normalized, 'currency');

        return $normalized;
    }

    public static function resetRates(): array
    {
        $defaults = self::DEFAULT_RATES;
        Setting::set(self::SETTINGS_KEY, $defaults, 'currency');
        return $defaults;
    }

    public static function rateFor(string $code, ?array $rates = null): float
    {
        $rates ??= self::getRates();
        $upper = self::normalizeCode($code, 'USD');
        $rate = $rates[$upper] ?? self::DEFAULT_RATES[$upper] ?? 1.0;
        return $rate > 0 ? (float) $rate : 1.0;
    }

    public static function convert(float $amount, string $from = 'USD', string $to = 'USD', ?array $rates = null): float
    {
        $rates ??= self::getRates();
        $fromCode = self::normalizeCode($from, 'USD');
        $toCode = self::normalizeCode($to, 'USD');

        if ($fromCode === $toCode) {
            return $amount;
        }

        $fromRate = self::rateFor($fromCode, $rates);
        $toRate = self::rateFor($toCode, $rates);

        $inUsd = $amount / $fromRate;
        $converted = $inUsd * $toRate;

        if ($toCode === 'INR' || $toCode === 'THB') {
            return (float) round($converted);
        }

        return round($converted, 2);
    }

    public static function toUsd(float $amount, string $from = 'USD', ?array $rates = null): float
    {
        $rates ??= self::getRates();
        $fromCode = self::normalizeCode($from, 'USD');
        if ($fromCode === 'USD') {
            return round($amount, 2);
        }

        $fromRate = self::rateFor($fromCode, $rates);
        return round($amount / $fromRate, 2);
    }

    public static function format(float $amount, string $currency = 'USD'): string
    {
        $code = self::normalizeCode($currency, 'USD');
        $symbol = '$';
        foreach (self::SUPPORTED_CURRENCIES as $meta) {
            if ($meta['code'] === $code) {
                $symbol = $meta['symbol'];
                break;
            }
        }

        $isWhole = abs($amount - round($amount)) < 0.005;
        $formatted = number_format($amount, $isWhole ? 0 : 2);

        return $code === 'AED' ? "{$formatted} AED" : "{$symbol}{$formatted}";
    }

    public static function currenciesWithRates(?array $rates = null): array
    {
        $rates ??= self::getRates();
        return array_map(function (array $meta) use ($rates) {
            $meta['rate'] = $rates[$meta['code']] ?? 1.0;
            return $meta;
        }, self::SUPPORTED_CURRENCIES);
    }
}
