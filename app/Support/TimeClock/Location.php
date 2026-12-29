<?php

namespace App\Support\TimeClock;

use App\Enums\PunchPlace;
use App\Models\TimeClockSetting;
use App\Models\WorkSite;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Where a punch was made. The phone only reports its reading. Whether that is
 * inside a work site is decided here.
 */
final readonly class Location
{
    /** A reading that may be off by more than this proves nothing. */
    private const int WORST_ACCURACY = 500;

    private const int EARTH_RADIUS = 6_371_000;

    private function __construct(
        public PunchPlace $place,
        public ?float $latitude = null,
        public ?float $longitude = null,
        public ?int $accuracy = null,
        public ?WorkSite $site = null,
        public ?int $distance = null,
    ) {}

    /**
     * The office network is enough on its own, also without a location.
     *
     * @param  iterable<WorkSite>  $sites
     * @param  array{latitude: float, longitude: float, accuracy: float}|null  $reading
     */
    public static function judge(TimeClockSetting $setting, iterable $sites, ?array $reading, ?string $ip): self
    {
        $onNetwork = $ip !== null && $setting->networks !== [] && IpUtils::checkIp($ip, $setting->networks);

        if ($reading === null) {
            return new self($onNetwork ? PunchPlace::Network : PunchPlace::NoLocation);
        }

        [$nearest, $distance] = self::nearest($sites, $reading['latitude'], $reading['longitude']);
        $isPrecise = $reading['accuracy'] <= self::WORST_ACCURACY;

        return new self(
            match (true) {
                $isPrecise && $nearest !== null && $distance <= $nearest->radius_m => PunchPlace::Site,
                $onNetwork => PunchPlace::Network,
                $isPrecise => PunchPlace::Outside,
                default => PunchPlace::Unclear,
            },
            $reading['latitude'],
            $reading['longitude'],
            (int) min(ceil($reading['accuracy']), 100_000_000),
            $nearest,
            $distance,
        );
    }

    /**
     * Pick the site whose edge is closest, with the distance to its centre.
     *
     * @param  iterable<WorkSite>  $sites
     * @return array{WorkSite|null, int|null}
     */
    private static function nearest(iterable $sites, float $latitude, float $longitude): array
    {
        $nearest = $distance = null;

        foreach ($sites as $site) {
            $away = self::metres($latitude, $longitude, $site->latitude, $site->longitude);

            if ($nearest === null || $away - $site->radius_m < $distance - $nearest->radius_m) {
                [$nearest, $distance] = [$site, $away];
            }
        }

        return [$nearest, $distance];
    }

    private static function metres(float $fromLatitude, float $fromLongitude, float $toLatitude, float $toLongitude): int
    {
        $half = sin(deg2rad($toLatitude - $fromLatitude) / 2) ** 2
            + cos(deg2rad($fromLatitude)) * cos(deg2rad($toLatitude)) * sin(deg2rad($toLongitude - $fromLongitude) / 2) ** 2;

        // Rounded up, so that a punch just past the edge is not inside.
        return (int) ceil(round(2 * self::EARTH_RADIUS * asin(min(1, sqrt($half))), 3));
    }
}
