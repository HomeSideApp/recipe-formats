# homeside/recipe-formats

Recipe formats as plain PHP. No framework, no I/O, no dependencies: give it a
step's text or a page's JSON-LD, get the same canonical recipe back.

## Why a package

The same Cooklang appears in three places — the web backend (PHP), the browser
(it has its own TypeScript port) and the mobile app (PHP) — and until now the
mobile app printed the markup raw because only two of the three had a parser.
Sharing the PHP implementation between the backend and the app removes the
duplicate without touching the API contract: whoever renders, parses.

## The canonical recipe

Every format returns the same `RecipeDraft`, so a caller maps a recipe once no
matter where it came from. It carries what a format can know: name, servings,
times, difficulty, tags, ingredients with quantity and unit, steps with their
section, cookware and timers in seconds. No ids, no ownership, no storage
paths, no product matches — those belong to the app that owns the recipe.

```php
use HomeSide\RecipeFormats\RecipeDraft;

$draft = RecipeDraft::fromArray(['name' => 'Tortilla', 'servings' => '4', ...]);
$draft->toArray();   // the same plain shape, typed
```

`fromArray()` tolerates loose parser output (`'4'` or `4`, missing keys, unknown
keys) and `toArray()` emits the stable shape both formats agree on.

## JSON-LD

```php
use HomeSide\RecipeFormats\JsonLd\Extractor;

$recipes = (new Extractor)->extract($html);   // every Recipe object in the page
$types   = (new Extractor)->findJsonLdTypes($html);
```

It reads HTML. It does not fetch it: the caller does the HTTP, decides what to
trust, and keeps its own client. Requires `ext-dom`.

## Normalizers

```php
use HomeSide\RecipeFormats\Support\DurationParser;
use HomeSide\RecipeFormats\Support\IngredientTextParser;

(new DurationParser)->parse('PT1H30M');    // 5400
(new DurationParser)->parse('1 hora 30 minutos');   // 5400

(new IngredientTextParser)->parse('200 g de arroz bomba');
// quantity 200.0, unit 'g', name 'arroz bomba'
```

## Vocabulary

| Syntax | Meaning | Example |
| --- | --- | --- |
| `@name{qty%unit}` | ingredient | `@ceite{2%cucharadas}` |
| `@name` | ingredient, no amount | `@sal` |
| `@name{qty%unit}(prep)` | ingredient with preparation | `@cebolla{1%unidad}(picada)` |
| `#name{}` | cookware | `#sartén{}` |
| `~name{duration}` | timer | `~reposo{1%hora}` |
| `@./Path/Recipe{}` | reference to another recipe | `@./Sauces/Salsa Verde{}` |

## Usage

```php
use HomeSide\RecipeFormats\Cooklang\Parser;

$parser = new Parser;

// Ordered segments with byte offsets, so a caller can slice the original text.
$segments = $parser->parseSegments('Calentar @aceite{2%cucharadas} en la #sartén durante ~precalentar{5 minutos}.');
// [['type' => 'ingredient', 'content' => 'aceite', 'quantity' => 2.0, 'unit' => 'cucharadas', ...], ...]

$parser->parseIngredients($text);   // name, quantity, unit, preparation, offsets
$parser->parseCookware($text);      // name, quantity, unit, offsets
$parser->parseTimers($text);        // name, duration_raw, duration_seconds, offsets
$parser->parseRecipeReferences($text);
$parser->parseAll($text);           // all four at once

$parser->hasCooklangSyntax($text);  // cheap check before parsing
$parser->toDisplayText($text);      // prose: markup out, timers as "(5 minutos)"
$parser->cleanText($text);          // prose for storage: no timers, no empty cookware
```

Segment types are `ingredient`, `cookware`, `timer` and `recipe`. Offsets are
byte offsets into the original string, which is why `toDisplayText()` can
rebuild the text without losing anything else.

Quantities accept fractions (`1/2` → `0.5`) and durations accept seconds,
minutes and hours in English and Spanish (`{5 minutos}`, `{1%hora}`, `{30s}`).

## Scope

This package parses and serializes formats. It does not fetch anything, store
anything, or know what a recipe model looks like: the app decides what to do
with the result. Fetching (and its HTTP client), product matching against a
household's catalog, and mapping to an app's own model stay in the app.

## Install

```bash
composer require homeside/recipe-formats:dev-develop
```

Private repository, so composer needs the git URL:

```json
{
    "repositories": [
        { "type": "git", "url": "git@github.com:HomeSideApp/recipe-formats.git" }
    ]
}
```
