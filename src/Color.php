<?php

declare(strict_types=1);

/*
 * This file is part of the "php-color" Composer package.
 *
 * (c) Konrad Michalik <hej@konradmichalik.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KonradMichalik\Color;

use KonradMichalik\Color\Exception\InvalidColorValue;
use Stringable;

use function is_finite;
use function sprintf;
use function strlen;

/**
 * Immutable color value object with conversion, luminance and contrast helpers.
 *
 * RGB is the canonical internal representation; HSL and hex are derived on demand.
 */
final readonly class Color implements Stringable
{
    /**
     * Relative luminance at which black and white text have equal contrast (sqrt(1.05 * 0.05) - 0.05).
     */
    public const float DARK_LUMINANCE_THRESHOLD = 0.179;

    private const string HEX_PATTERN = '/^#?([0-9a-f]{3}|[0-9a-f]{6})$/i';

    private function __construct(
        private Rgb $rgb,
    ) {}

    public function __toString(): string
    {
        return $this->toHex();
    }

    public static function fromRgb(int $red, int $green, int $blue): self
    {
        return new self(new Rgb($red, $green, $blue));
    }

    public static function fromRgbObject(Rgb $rgb): self
    {
        return new self($rgb);
    }

    /**
     * Accepts "#aabbcc", "aabbcc", "#abc" and "abc" (case-insensitive).
     */
    public static function fromHex(string $hex): self
    {
        if (1 !== preg_match(self::HEX_PATTERN, trim($hex), $matches)) {
            throw InvalidColorValue::forHex($hex);
        }

        return self::fromHexDigits($matches[1]);
    }

    public static function fromHsl(float $hue, float $saturation, float $lightness): self
    {
        return self::fromHslObject(new Hsl(fmod(fmod($hue, 360.0) + 360.0, 360.0), $saturation, $lightness));
    }

    /**
     * Parses a single color string in hex, "rgb(r, g, b)" or "hsl(h, s%, l%)" notation.
     *
     * Whitespace is ignored, prefixes are case-insensitive and the HSL percent signs are optional.
     */
    public static function fromString(string $value): self
    {
        $trimmed = trim($value);

        if (1 === preg_match('/^rgb\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*\)$/i', $trimmed, $matches)) {
            return self::fromRgb((int) $matches[1], (int) $matches[2], (int) $matches[3]);
        }

        if (1 === preg_match('/^hsl\(\s*(-?\d+(?:\.\d+)?)\s*,\s*(\d+(?:\.\d+)?)%?\s*,\s*(\d+(?:\.\d+)?)%?\s*\)$/i', $trimmed, $matches)) {
            return self::fromHsl((float) $matches[1], (float) $matches[2], (float) $matches[3]);
        }

        if (1 === preg_match(self::HEX_PATTERN, $trimmed, $matches)) {
            return self::fromHexDigits($matches[1]);
        }

        throw InvalidColorValue::forString($value);
    }

    /**
     * Like {@see fromString()}, but returns null instead of throwing on invalid input.
     *
     * Ideal for fallbacks: Color::tryFromString($value) ?? $default.
     */
    public static function tryFromString(string $value): ?self
    {
        try {
            return self::fromString($value);
        } catch (InvalidColorValue) {
            return null;
        }
    }

    public static function fromHslObject(Hsl $hsl): self
    {
        $h = $hsl->hue / 360.0;
        $s = $hsl->saturation / 100.0;
        $l = $hsl->lightness / 100.0;

        if (0.0 === $s) {
            $value = (int) round($l * 255);

            return new self(new Rgb($value, $value, $value));
        }

        $q = $l < 0.5 ? $l * (1 + $s) : $l + $s - ($l * $s);
        $p = (2 * $l) - $q;

        return new self(new Rgb(
            (int) round(self::hueToChannel($p, $q, $h + 1 / 3) * 255),
            (int) round(self::hueToChannel($p, $q, $h) * 255),
            (int) round(self::hueToChannel($p, $q, $h - 1 / 3) * 255),
        ));
    }

    public function toRgb(): Rgb
    {
        return $this->rgb;
    }

    public function toHex(): string
    {
        return sprintf('#%02x%02x%02x', $this->rgb->red, $this->rgb->green, $this->rgb->blue);
    }

    public function toHsl(): Hsl
    {
        $r = $this->rgb->red / 255;
        $g = $this->rgb->green / 255;
        $b = $this->rgb->blue / 255;

        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;

        if ($max === $min) {
            return new Hsl(0.0, 0.0, $l * 100);
        }

        $d = $max - $min;
        $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);

        $h = match ($max) {
            $r => ($g - $b) / $d + ($g < $b ? 6 : 0),
            $g => ($b - $r) / $d + 2,
            default => ($r - $g) / $d + 4,
        };

        return new Hsl(($h / 6) * 360, $s * 100, $l * 100);
    }

    /**
     * Relative luminance per WCAG 2.x, in range 0.0 (black) to 1.0 (white).
     */
    public function relativeLuminance(): float
    {
        return 0.2126 * $this->linearize($this->rgb->red)
            + 0.7152 * $this->linearize($this->rgb->green)
            + 0.0722 * $this->linearize($this->rgb->blue);
    }

    /**
     * WCAG 2.x contrast ratio between this color and another, in range 1.0 to 21.0.
     */
    public function contrastRatio(self $other): float
    {
        $a = $this->relativeLuminance();
        $b = $other->relativeLuminance();
        $lighter = max($a, $b);
        $darker = min($a, $b);

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    /**
     * Whether the relative luminance (linear, not perceptual) is below the threshold.
     *
     * The default matches {@see optimalTextColor()}: a dark color gets white text.
     */
    public function isDark(float $threshold = self::DARK_LUMINANCE_THRESHOLD): bool
    {
        return $this->relativeLuminance() < $threshold;
    }

    public function isLight(float $threshold = self::DARK_LUMINANCE_THRESHOLD): bool
    {
        return !$this->isDark($threshold);
    }

    /**
     * Returns whichever candidate has the higher contrast against this color.
     * Defaults to black vs. white, making it ideal for readable text on a background.
     */
    public function optimalTextColor(?self $dark = null, ?self $light = null): self
    {
        $dark ??= self::fromRgb(0, 0, 0);
        $light ??= self::fromRgb(255, 255, 255);

        return $this->contrastRatio($dark) >= $this->contrastRatio($light) ? $dark : $light;
    }

    public function withLightness(float $lightness): self
    {
        $hsl = $this->toHsl();

        return self::fromHsl($hsl->hue, $hsl->saturation, $lightness);
    }

    /**
     * Scales every RGB channel by the given factor, clamped to 0-255.
     *
     * A factor of 0.5 halves the brightness; values above 1.0 brighten and are
     * clamped so the Rgb constructor never receives an out-of-range channel.
     */
    public function scaleRgb(float $factor): self
    {
        if (!is_finite($factor) || $factor < 0.0) {
            throw InvalidColorValue::forScaleFactor($factor);
        }

        return new self(new Rgb(
            $this->scaleChannel($this->rgb->red, $factor),
            $this->scaleChannel($this->rgb->green, $factor),
            $this->scaleChannel($this->rgb->blue, $factor),
        ));
    }

    /**
     * @deprecated since 0.4.0, use {@see scaleRgb()}. Despite its name it brightens for factors above 1.0
     *             and keeps only the given share of the brightness, so `darken(0.2)` is not "20 % darker"
     */
    public function darken(float $factor): self
    {
        return $this->scaleRgb($factor);
    }

    public function equals(self $other): bool
    {
        return $this->rgb->equals($other->rgb);
    }

    private static function fromHexDigits(string $digits): self
    {
        if (3 === strlen($digits)) {
            $digits = $digits[0].$digits[0].$digits[1].$digits[1].$digits[2].$digits[2];
        }

        return new self(new Rgb(
            (int) hexdec(substr($digits, 0, 2)),
            (int) hexdec(substr($digits, 2, 2)),
            (int) hexdec(substr($digits, 4, 2)),
        ));
    }

    private static function hueToChannel(float $p, float $q, float $t): float
    {
        $t = fmod(fmod($t, 1.0) + 1.0, 1.0);

        return match (true) {
            $t < 1 / 6 => $p + ($q - $p) * 6 * $t,
            $t < 1 / 2 => $q,
            $t < 2 / 3 => $p + ($q - $p) * (2 / 3 - $t) * 6,
            default => $p,
        };
    }

    private function scaleChannel(int $channel, float $factor): int
    {
        return (int) round(min(255.0, $channel * $factor));
    }

    private function linearize(int $channel): float
    {
        $c = $channel / 255;

        return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    }
}
