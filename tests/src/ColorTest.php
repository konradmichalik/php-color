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

namespace KonradMichalik\Color\Tests;

use KonradMichalik\Color\{Color, Rgb};
use KonradMichalik\Color\Exception\InvalidColorValue;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

use function sprintf;

final class ColorTest extends TestCase
{
    #[Test]
    #[DataProvider('hexProvider')]
    public function fromHexParsesValidValues(string $input, string $expectedHex): void
    {
        self::assertSame($expectedHex, Color::fromHex($input)->toHex());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function hexProvider(): iterable
    {
        yield 'long with hash' => ['#aabbcc', '#aabbcc'];
        yield 'long without hash' => ['aabbcc', '#aabbcc'];
        yield 'short with hash' => ['#abc', '#aabbcc'];
        yield 'short without hash' => ['abc', '#aabbcc'];
        yield 'uppercase' => ['#AABBCC', '#aabbcc'];
        yield 'whitespace' => ['  #fff  ', '#ffffff'];
    }

    #[Test]
    #[DataProvider('invalidHexProvider')]
    public function fromHexRejectsInvalidValues(string $input): void
    {
        $this->expectException(InvalidColorValue::class);

        Color::fromHex($input);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidHexProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'too short' => ['#ab'];
        yield 'wrong length' => ['#abcde'];
        yield 'non-hex chars' => ['#gghhii'];
        yield 'repeated hash' => ['##abc'];
    }

    #[Test]
    public function fromRgbRoundTripsToHex(): void
    {
        self::assertSame('#ff8800', Color::fromRgb(255, 136, 0)->toHex());
    }

    #[Test]
    public function fromRgbObjectWrapsTheGivenValue(): void
    {
        $rgb = new Rgb(255, 136, 0);

        self::assertTrue($rgb->equals(Color::fromRgbObject($rgb)->toRgb()));
    }

    #[Test]
    public function toRgbReturnsCanonicalChannels(): void
    {
        self::assertSame([51, 102, 204], Color::fromHex('#3366cc')->toRgb()->toArray());
    }

    #[Test]
    public function handlesGrayscaleInBothDirections(): void
    {
        // toHsl with max === min (achromatic)
        $gray = Color::fromHex('#808080');
        self::assertSame(0.0, $gray->toHsl()->saturation);
        self::assertSame(0.0, $gray->toHsl()->hue);

        // fromHsl with saturation 0 (achromatic)
        self::assertSame('#808080', Color::fromHsl(0.0, 0.0, 50.196078431)->toHex());
        self::assertSame('#ffffff', Color::fromHsl(120.0, 0.0, 100.0)->toHex());
    }

    #[Test]
    public function fromRgbRejectsOutOfRangeChannel(): void
    {
        $this->expectException(InvalidColorValue::class);

        Color::fromRgb(256, 0, 0);
    }

    #[Test]
    public function hslRoundTripIsStable(): void
    {
        $color = Color::fromHex('#3366cc');
        $hsl = $color->toHsl();

        self::assertSame($color->toHex(), Color::fromHsl($hsl->hue, $hsl->saturation, $hsl->lightness)->toHex());
    }

    #[Test]
    public function fromHslNormalizesHue(): void
    {
        self::assertTrue(Color::fromHsl(360.0, 50.0, 50.0)->equals(Color::fromHsl(0.0, 50.0, 50.0)));
        self::assertTrue(Color::fromHsl(-120.0, 50.0, 50.0)->equals(Color::fromHsl(240.0, 50.0, 50.0)));
    }

    #[Test]
    public function relativeLuminanceMatchesReferenceExtremes(): void
    {
        self::assertEqualsWithDelta(0.0, Color::fromHex('#000000')->relativeLuminance(), 0.0001);
        self::assertEqualsWithDelta(1.0, Color::fromHex('#ffffff')->relativeLuminance(), 0.0001);
    }

    #[Test]
    public function contrastRatioOfBlackAndWhiteIsMaximal(): void
    {
        self::assertEqualsWithDelta(
            21.0,
            Color::fromHex('#000')->contrastRatio(Color::fromHex('#fff')),
            0.01,
        );
    }

    #[Test]
    public function optimalTextColorPicksReadableColor(): void
    {
        self::assertSame('#ffffff', Color::fromHex('#222222')->optimalTextColor()->toHex());
        self::assertSame('#000000', Color::fromHex('#eeeeee')->optimalTextColor()->toHex());
    }

    #[Test]
    public function isDarkAndIsLightAreComplementary(): void
    {
        $dark = Color::fromHex('#101010');
        self::assertTrue($dark->isDark());
        self::assertFalse($dark->isLight());

        $light = Color::fromHex('#f0f0f0');
        self::assertTrue($light->isLight());
        self::assertFalse($light->isDark());
    }

    #[Test]
    public function isDarkAgreesWithOptimalTextColorForEveryGrey(): void
    {
        for ($value = 0; $value <= 255; ++$value) {
            $grey = Color::fromRgb($value, $value, $value);

            self::assertSame(
                '#ffffff' === $grey->optimalTextColor()->toHex(),
                $grey->isDark(),
                sprintf('isDark() and optimalTextColor() disagree for %s.', $grey->toHex()),
            );
        }
    }

    #[Test]
    public function midToneGreyIsLightWithTheDefaultThreshold(): void
    {
        $grey = Color::fromHex('#808080');

        self::assertTrue($grey->isLight());
        self::assertSame('#000000', $grey->optimalTextColor()->toHex());
    }

    #[Test]
    public function isDarkAcceptsACustomThreshold(): void
    {
        $grey = Color::fromHex('#808080');

        self::assertTrue($grey->isDark(0.5));
        self::assertFalse($grey->isDark(Color::DARK_LUMINANCE_THRESHOLD));
    }

    #[Test]
    public function withLightnessReturnsNewInstance(): void
    {
        $color = Color::fromHex('#3366cc');
        $lighter = $color->withLightness(90.0);

        self::assertNotSame($color->toHex(), $lighter->toHex());
        self::assertGreaterThan($color->relativeLuminance(), $lighter->relativeLuminance());
    }

    #[Test]
    public function scaleRgbHalvesEachChannel(): void
    {
        // round(255 * 0.5) === 128 per channel
        self::assertSame('#808080', Color::fromHex('#ffffff')->scaleRgb(0.5)->toHex());
        self::assertSame('#1a3366', Color::fromHex('#3366cc')->scaleRgb(0.5)->toHex());
    }

    #[Test]
    public function scaleRgbWithFactorOneIsIdentity(): void
    {
        self::assertSame('#3366cc', Color::fromHex('#3366cc')->scaleRgb(1.0)->toHex());
    }

    #[Test]
    public function scaleRgbClampsBrightenedChannelsToMax(): void
    {
        self::assertSame('#ffffff', Color::fromHex('#808080')->scaleRgb(4.0)->toHex());
    }

    #[Test]
    public function scaleRgbReturnsNewInstanceWithoutMutating(): void
    {
        $color = Color::fromHex('#3366cc');
        $scaled = $color->scaleRgb(0.5);

        self::assertNotSame($color, $scaled);
        self::assertSame('#3366cc', $color->toHex());
    }

    #[Test]
    public function scaleRgbRejectsNegativeFactor(): void
    {
        $this->expectException(InvalidColorValue::class);

        Color::fromHex('#3366cc')->scaleRgb(-0.5);
    }

    #[Test]
    #[DataProvider('scaleFactorProvider')]
    public function darkenDelegatesToScaleRgb(float $factor): void
    {
        $color = Color::fromHex('#3366cc');

        self::assertSame($color->scaleRgb($factor)->toHex(), $color->darken($factor)->toHex());
    }

    /**
     * @return iterable<string, array{float}>
     */
    public static function scaleFactorProvider(): iterable
    {
        yield 'half' => [0.5];
        yield 'identity' => [1.0];
        yield 'brighten with clamp' => [2.5];
        yield 'to black' => [0.0];
    }

    #[Test]
    public function stringableReturnsHex(): void
    {
        self::assertSame('#abcdef', (string) Color::fromHex('#abcdef'));
    }

    #[Test]
    #[DataProvider('stringProvider')]
    public function fromStringParsesAllSupportedFormats(string $input, string $expectedHex): void
    {
        self::assertSame($expectedHex, Color::fromString($input)->toHex());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function stringProvider(): iterable
    {
        yield 'hex long with hash' => ['#ff0000', '#ff0000'];
        yield 'hex short without hash' => ['f00', '#ff0000'];
        yield 'hex with whitespace' => ['  #ff0000  ', '#ff0000'];
        yield 'rgb' => ['rgb(255, 0, 0)', '#ff0000'];
        yield 'rgb without spaces' => ['rgb(255,0,0)', '#ff0000'];
        yield 'rgb uppercase prefix' => ['RGB(255, 0, 0)', '#ff0000'];
        yield 'hsl with percent' => ['hsl(0, 100%, 50%)', '#ff0000'];
        yield 'hsl without percent uppercase' => ['HSL(0,100,50)', '#ff0000'];
        yield 'hsl with extra whitespace' => ['hsl(  0 ,  100% ,  50% )', '#ff0000'];
    }

    #[Test]
    #[DataProvider('invalidStringProvider')]
    public function fromStringRejectsUnparseableValues(string $input): void
    {
        $this->expectException(InvalidColorValue::class);

        Color::fromString($input);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidStringProvider(): iterable
    {
        yield 'named color' => ['transparent'];
        yield 'gibberish' => ['foo'];
        yield 'repeated hash' => ['####fff'];
        yield 'empty' => [''];
    }

    #[Test]
    public function tryFromStringReturnsColorForValidValue(): void
    {
        self::assertSame('#ff0000', Color::tryFromString('rgb(255, 0, 0)')?->toHex());
    }

    #[Test]
    #[DataProvider('invalidStringProvider')]
    public function tryFromStringReturnsNullForInvalidValue(string $input): void
    {
        self::assertNull(Color::tryFromString($input));
    }

    #[Test]
    public function toRgbaStringDelegatesToRgb(): void
    {
        self::assertSame('rgba(255, 0, 0, 1)', Color::fromHex('#ff0000')->toRgbaString());
        self::assertSame('rgba(255, 0, 0, 0.8)', Color::fromHex('#ff0000')->toRgbaString(0.8));
    }

    #[Test]
    #[DataProvider('nonFiniteProvider')]
    public function scaleRgbRejectsNonFiniteFactor(float $factor): void
    {
        $this->expectException(InvalidColorValue::class);

        Color::fromHex('#3366cc')->scaleRgb($factor);
    }

    #[Test]
    #[DataProvider('hugeFactorProvider')]
    public function scaleRgbClampsHugeFactorsToWhite(float $factor): void
    {
        self::assertSame('#ffffff', Color::fromHex('#336699')->scaleRgb($factor)->toHex());
    }

    #[Test]
    public function scaleRgbKeepsBlackChannelsBlackForHugeFactors(): void
    {
        self::assertSame('#ff0000', Color::fromHex('#330000')->scaleRgb(1e18)->toHex());
    }

    #[Test]
    #[DataProvider('nonFiniteProvider')]
    public function fromHslRejectsNonFiniteComponents(float $value): void
    {
        foreach ([[$value, 50.0, 50.0], [10.0, $value, 50.0], [10.0, 50.0, $value]] as [$h, $s, $l]) {
            try {
                Color::fromHsl($h, $s, $l);
                self::fail(sprintf('fromHsl(%s, %s, %s) was accepted.', $h, $s, $l));
            } catch (InvalidColorValue) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * @return iterable<string, array{float}>
     */
    public static function nonFiniteProvider(): iterable
    {
        yield 'NAN' => [\NAN];
        yield 'INF' => [\INF];
        yield '-INF' => [-\INF];
    }

    /**
     * @return iterable<string, array{float}>
     */
    public static function hugeFactorProvider(): iterable
    {
        yield '1e17' => [1e17];
        yield '1e18' => [1e18];
        yield '1e300' => [1e300];
    }
}
