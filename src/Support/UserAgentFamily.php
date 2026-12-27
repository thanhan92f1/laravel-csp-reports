<?php

namespace LaravelCspReports\Support;

/**
 * Coarse browser-family detection. Only the family is stored, never the
 * full user agent string, to keep reports free of fingerprinting data.
 */
final class UserAgentFamily
{
    /**
     * Ordered: the first matching rule wins, because most browsers include
     * the tokens of the engines they are derived from.
     */
    private const RULES = [
        '/bot\b|crawler|spider|headlesschrome|lighthouse/i' => 'Bot',
        '/\bEdg(e|A|iOS)?\//' => 'Edge',
        '/\bOPR\/|\bOpera\b/' => 'Opera',
        '/\bSamsungBrowser\//' => 'Samsung Internet',
        '/\bFirefox\/|\bFxiOS\//' => 'Firefox',
        '/\bCriOS\/|\bChrome\/|\bChromium\//' => 'Chrome',
        '/\bVersion\/[\d.]+.*\bSafari\//' => 'Safari',
    ];

    public static function detect(?string $userAgent): ?string
    {
        if ($userAgent === null || trim($userAgent) === '') {
            return null;
        }

        foreach (self::RULES as $pattern => $family) {
            if (preg_match($pattern, $userAgent) === 1) {
                return $family;
            }
        }

        return 'Other';
    }
}
