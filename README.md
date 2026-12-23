<div align="center">

![icon](icon.png)

# Color

[![Coverage](https://img.shields.io/coverallsCoverage/github/konradmichalik/php-color?logo=coveralls)](https://coveralls.io/github/konradmichalik/php-color)
[![CGL](https://img.shields.io/github/actions/workflow/status/konradmichalik/php-color/cgl.yml?label=cgl&logo=github)](https://github.com/konradmichalik/php-color/actions/workflows/cgl.yml)
[![Tests](https://img.shields.io/github/actions/workflow/status/konradmichalik/php-color/tests.yml?label=tests&logo=github)](https://github.com/konradmichalik/php-color/actions/workflows/tests.yml)
[![Supported PHP Versions](https://img.shields.io/packagist/dependency-v/konradmichalik/php-color/php?logo=php)](https://packagist.org/packages/konradmichalik/php-color)
[![License](https://img.shields.io/packagist/l/konradmichalik/php-color)](LICENSE.md)

</div>

A small, **framework-agnostic** PHP library for color conversion, luminance, contrast and deterministic string-to-color hashing. No runtime dependencies.

## ✨ Features

- Immutable `Color` value object with `Rgb` and `Hsl` companions
- Lossless conversion between hex, RGB and HSL
- Multi-format string parsing via `fromString()` / `tryFromString()`
- CSS `rgb()` / `rgba()` output with optional alpha channel
- WCAG 2.x relative luminance and contrast ratio
- `optimalTextColor()` picks a readable text color for any background
- Deterministic string → color hashing (SHA-256/HSL or CRC32)

## 🔥 Installation

[![Packagist](https://img.shields.io/packagist/v/konradmichalik/php-color?label=version&logo=packagist)](https://packagist.org/packages/konradmichalik/php-color)
[![Packagist Downloads](https://img.shields.io/packagist/dt/konradmichalik/php-color?color=brightgreen)](https://packagist.org/packages/konradmichalik/php-color)

```bash
composer require konradmichalik/php-color
```

## 🚀 Quick start

```php
use KonradMichalik\Color\Color;

$background = Color::fromString('rgb(34, 34, 34)');

$background->toHex();                     // "#222222"
$background->optimalTextColor()->toHex(); // "#ffffff"
```

## ⚡ Usage

### Conversion

```php
use KonradMichalik\Color\Color;

$color = Color::fromHex('#3366cc');

$color->toRgb();          // Rgb(51, 102, 204)
$color->toHsl();          // Hsl(220.0, 60.0, 50.0)
$color->toHex();          // "#3366cc"

Color::fromRgb(51, 102, 204)->toHex();      // "#3366cc"
Color::fromHsl(220, 60, 50)->toHex();       // "#3366cc"
$color->withLightness(85)->toHex();         // a lighter variant (HSL space)
$color->scaleRgb(0.5)->toHex();             // halve each RGB channel → "#1a3366"
$color->darken(0.5)->toHex();               // alias for scaleRgb()
```

`scaleRgb()` multiplies every RGB channel by the factor (clamped to `0` to `255`), while `withLightness()` works in HSL space, so use `scaleRgb()` for plain per-channel brightness math. `darken()` is an alias. Factors below `0.0`, `NAN` and `INF` throw `InvalidColorValue`:

```php
use KonradMichalik\Color\ColorHasher;

ColorHasher::crc32()->hash($string)->scaleRgb(0.5)->toHex(); // darkened avatar color
```

Short hex (`#abc`), missing `#` and surrounding whitespace are all accepted. Invalid values throw `KonradMichalik\Color\Exception\InvalidColorValue`.

### Parsing arbitrary strings

`fromString()` accepts hex, `rgb(r, g, b)` and `hsl(h, s%, l%)` in one call. Whitespace is ignored, prefixes are case-insensitive and the HSL percent signs are optional:

```php
Color::fromString('#ff0000');          // red
Color::fromString('f00');              // red
Color::fromString('rgb(255, 0, 0)');   // red
Color::fromString('hsl(0, 100%, 50%)'); // red
Color::fromString('HSL(0,100,50)');    // red
```

Use `tryFromString()` for fallbacks; it returns `null` instead of throwing:

```php
Color::tryFromString($userInput) ?? Color::fromHex('#cccccc');
```

### CSS output with alpha

```php
$rgb = Color::fromHex('#ff0000')->toRgb();

$rgb->toCssString();        // "rgb(255, 0, 0)"
$rgb->toCssString(0.8);     // "rgba(255, 0, 0, 0.8)"

Color::fromHex('#ff0000')->toRgbaString(0.8); // "rgba(255, 0, 0, 0.8)"
```

The model stays RGB-only; alpha is an output concern. Values outside `0.0` to `1.0`, `NAN` and `INF` throw `KonradMichalik\Color\Exception\InvalidColorValue`.

### Contrast & readable text

```php
$background = Color::fromHex('#222222');

$background->relativeLuminance();                  // 0.0159…
$background->contrastRatio(Color::fromHex('#fff')); // 15.9…
$background->isDark();                              // true
$background->optimalTextColor()->toHex();          // "#ffffff"
```

`optimalTextColor()` returns whichever candidate (black/white by default, or two custom colors) has the higher contrast against the background.

`isDark()` and `isLight()` compare the relative luminance with a threshold of `0.179` (`Color::DARK_LUMINANCE_THRESHOLD`), the point where black and white text have equal contrast. A dark color is therefore one that needs white text. Relative luminance is linear, so a threshold of `0.5` would only match very light colors (about `#bcbcbc`). Pass your own threshold as the argument if you need that.

### Deterministic colors from strings

For avatar backgrounds or tag colors, the same input always yields the same color:

```php
use KonradMichalik\Color\ColorHasher;

$hasher = ColorHasher::hsl();              // balanced SHA-256 → HSL (recommended)
$hasher->hash('konrad@example.com');       // stable Color

$hasher = ColorHasher::hsl(saturation: 70, lightness: 45);
$hasher = ColorHasher::crc32();            // lightweight CRC32 → hex
```

Need a custom mapping? Implement `KonradMichalik\Color\Hashing\HashStrategy` and pass it to `new ColorHasher($strategy)`.

## 🧑‍💻 Contributing

Please have a look at [`CONTRIBUTING.md`](CONTRIBUTING.md).

## ⭐ License

This project is licensed under [GPL-2.0-or-later](LICENSE.md).
