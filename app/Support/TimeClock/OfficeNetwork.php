<?php

namespace App\Support\TimeClock;

/**
 * An IP address or range that belongs to the office internet, such as
 * 203.0.113.7 or 203.0.113.0/24.
 */
final class OfficeNetwork
{
    /** Wider ranges would cover the customers of a whole provider. */
    private const int WIDEST_V4 = 20;

    private const int WIDEST_V6 = 48;

    /**
     * Say what is wrong with an entry. Null when it can be saved.
     */
    public static function error(string $network): ?string
    {
        [$address, $bits] = [...explode('/', $network, 2), null];
        $isV4 = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
        $isV6 = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;

        if ((! $isV4 && ! $isV6) || ($bits !== null && (preg_match('/^\d{1,3}$/', $bits) !== 1 || (int) $bits > ($isV4 ? 32 : 128)))) {
            return __('Enter an IP address, such as 203.0.113.7.');
        }

        if ($bits !== null && (int) $bits < ($isV4 ? self::WIDEST_V4 : self::WIDEST_V6)) {
            return __('This range is too wide and would include people outside your office.');
        }

        return null;
    }

    /**
     * Describe the network a request comes from, for the button that adds it.
     *
     * @return array{value: string, isPublic: bool}|null
     */
    public static function of(?string $ip): ?array
    {
        if ($ip === null || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        return [
            'value' => self::entry($ip),
            // Addresses inside the office or this computer say nothing about
            // which internet connection somebody uses.
            'isPublic' => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false,
        ];
    }

    private static function entry(string $ip): string
    {
        $packed = (string) inet_pton($ip);

        // With IPv6 each device has its own address. The first half is shared.
        return strlen($packed) === 4 || $ip === '::1'
            ? $ip
            : inet_ntop(substr($packed, 0, 8).str_repeat("\0", 8)).'/64';
    }
}
