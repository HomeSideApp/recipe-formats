# homeside/recipe-formats

Recipe formats as one canonical shape, in plain PHP. Give it a Cooklang document
or the JSON-LD block of a recipe page and get the same `RecipeDraft` back: name,
times, servings, tags, ingredients with quantity and unit, steps with their
section, cookware and timers in seconds.

It does not fetch, store or map anything: no HTTP client, no database, no
framework. You bring the bytes, it returns a plain object.

## Who it is for

PHP applications that need to import recipes from more than one source — a
Cooklang library on disk, a schema.org page saved by a user, a form where
someone types `200 g de arroz bomba` — and want one shape to map into their own
model, without each importer inventing its own.

## Requirements

- PHP 8.3 or newer
- `ext-dom` (used by the JSON-LD extractor)
- Composer 2

There are no runtime dependencies.

## Installation

```bash
composer require homeside/recipe-formats
```

## Usage

### Cooklang

`Cooklang\Extractor` turns a whole document — front matter, steps, sections,
notes — into a draft. Steps keep their Cooklang syntax, because that text is
what the user edits and what your renderer decorates.

```php
use HomeSide\RecipeFormats\Cooklang\Extractor;

$draft = (new Extractor)->extract(<<<'COOKLANG'
---
title: Spanish omelette
servings: 4
prep time: 15 minutes
cook time: 25 minutes
tags: [egg, potato]
---

Heat @olive oil{250%ml} in the #frying pan{} and set ~{4%minutes}.

Beat @eggs{5%units} with @salt{1%tsp}.
COOKLANG);

$draft->name;                  // 'Spanish omelette'
$draft->prepSeconds;           // 900
$draft->ingredients[0]->name;  // 'olive oil'
$draft->ingredients[0]->unit;  // 'ml'
$draft->cookware[0]->name;     // 'frying pan'
$draft->steps[0]->timers[0]->seconds; // 240
$draft->warnings;              // [] — codes such as 'invalid_prep_time' otherwise
```

Front matter fields read: `title`, `description`, `servings`, `prep time`,
`cook time`, `difficulty`, `cuisine`, `locale`, `author`, `source`, `collection`
and `tags`.

### JSON-LD

`JsonLd\Extractor` reads HTML and pulls out the schema.org `Recipe` objects;
`JsonLd\RecipeExtractor` normalizes one of them into a draft.

```php
use HomeSide\RecipeFormats\JsonLd\Extractor;
use HomeSide\RecipeFormats\JsonLd\RecipeExtractor;

$objects = (new Extractor)->extract($html);          // every Recipe object on the page
$types   = (new Extractor)->findJsonLdTypes($html);  // e.g. ['Recipe', 'Organization']

$draft = (new RecipeExtractor)->extract($objects[0]);
$draft->servings;   // from recipeYield: 4 for "4", 4 for "4 servings", null for "one large tray"
$draft->yieldText;  // '4 servings' — the phrase is kept verbatim
```

Publishers disagree about everything, so instructions are accepted as one block
of text, a list of strings, `HowToStep` objects (each step also collects
its `image` / `imageObject` URLs into `Step::$images`), or sections nested in
`HowToSection` (the section name is copied onto each step). Anything unreadable
becomes a warning code instead of an exception, so an import never dies on one
bad field.

### Ingredient lines and durations

```php
use HomeSide\RecipeFormats\Support\DurationParser;
use HomeSide\RecipeFormats\Support\IngredientTextParser;

$durations = new DurationParser;
$durations->parseIso8601('PT1H30M');            // 5400
$durations->parseHuman('1 hour 30 minutes');    // 5400
$durations->parse('PT15M');                     // 900 — ISO 8601 or human, detected

$parsed = (new IngredientTextParser)->parse('200 g de arroz bomba');
// [
//     'original_text' => '200 g de arroz bomba',
//     'quantity' => 200.0,
//     'quantity_text' => null,
//     'unit' => 'g',
//     'name' => 'arroz bomba',
//     'preparation' => null,
//     'notes' => null,
// ]
```

`IngredientTextParser` recognizes Spanish unit words (`g`, `ml`, `taza`,
`cucharada`, `pizca`, `diente`, `puñado`, …) and Spanish preparation keywords
after a comma (`cortadas`, `picadas`, `en rodajas`, …); the recognized words are
the data table at the top of the class. A count with no unit (`2 cebollas`) is
still a quantity, and a line with no parseable amount (`una pizca de sal`) keeps
its wording in `quantity_text` with an empty `name`.

### The canonical draft

Every extractor returns a `RecipeDraft`. `RecipeDraft::fromArray()` accepts the
loose output of any parser and tolerates `'4'` or `4`, missing keys and unknown
keys; `toArray()` emits the stable shape both formats agree on.

```php
use HomeSide\RecipeFormats\RecipeDraft;

$draft = RecipeDraft::fromArray(['name' => 'Omelette', 'servings' => '4']);
$draft->servings; // 4
$draft->toArray(); // the same plain shape, typed
```

## Public surface

| Class | Members |
| --- | --- |
| `RecipeDraft` | properties `name`, `description`, `servings`, `yieldText`, `prepSeconds`, `cookSeconds`, `totalSeconds`, `difficulty`, `cuisine`, `locale`, `author`, `sourceUrl`, `imageUrl`, `collectionPath`, `tags`, `suitableForDiet`, `sections`, `ingredients`, `steps`, `cookware`, `timers`, `notes`, `warnings`; `fromArray(array): self`, `toArray(): array`, `floatOrNull(mixed): ?float`, `intOrNull(mixed): ?int`, `stringOrNull(mixed): ?string` |
| `Ingredient` | `name`, `quantity`, `quantityText`, `unit`, `preparation`, `optional`; `toArray()` |
| `Step` | `description`, `section`, `timers`, `images` (one or more image URLs, in display order); `toArray()` |
| `Cookware` | `name`, `quantity`, `unit`; `toArray()` |
| `Timer` | `name`, `seconds`; `toArray()` |
| `Cooklang\Extractor` | `extract(string $content): RecipeDraft`; `WARNING_INVALID_PREP_TIME`, `WARNING_INVALID_COOK_TIME` |
| `Cooklang\Parser` | `parseSegments()`, `parseIngredients()`, `parseCookware()`, `parseTimers()`, `parseRecipeReferences()`, `parseAll()`, `parseDurationToSeconds()`, `hasCooklangSyntax()`, `toDisplayText()`, `cleanText()` |
| `JsonLd\Extractor` | `extract(string $html): array`, `findJsonLdTypes(string $html): array` |
| `JsonLd\RecipeExtractor` | `extract(array $jsonLd): RecipeDraft`; `WARNING_INVALID_NAME`, `WARNING_INVALID_PREP_TIME`, `WARNING_INVALID_COOK_TIME`, `WARNING_INVALID_TOTAL_TIME` |
| `Support\DurationParser` | `parseIso8601()`, `parseHuman()`, `parse()` — all `string` to seconds |
| `Support\IngredientTextParser` | `parse(string $text): array` |

`Cooklang\Parser` is the low-level layer: `parseSegments()` returns the ordered
`ingredient`, `cookware`, `timer` and `recipe` references with byte offsets, so
you can slice the original text. `toDisplayText()` drops the markup and renders
timers as `(5 minutes)`; `cleanText()` removes timers and empty cookware.

Warning codes are plain strings shared by both extractors where the problem is
the same; the wording a user sees is yours to choose.

| Code | Meaning |
| --- | --- |
| `invalid_name` | `name` was present but not a string |
| `invalid_prep_time` | `prep time` / `prepTime` could not be parsed |
| `invalid_cook_time` | `cook time` / `cookTime` could not be parsed |
| `invalid_total_time` | `totalTime` could not be parsed (JSON-LD only) |

Exceptions: `DurationParser::parseIso8601()` and `parseHuman()` throw
`InvalidArgumentException` for input they cannot read. Both extractors catch it
and record a warning code, so they do not throw on unreadable source data.
`JsonLd\Extractor` ignores broken JSON-LD blocks.

Configuration: none. There are no config keys, no service provider and no
container bindings; everything is a plain object you construct.

## Cooklang vocabulary

| Syntax | Meaning | Example |
| --- | --- | --- |
| `@name{qty%unit}` | ingredient | `@olive oil{2%tablespoons}` |
| `@name` | ingredient, no amount | `@salt` |
| `@name{qty%unit}(prep)` | ingredient with preparation | `@onion{1%unit}(chopped)` |
| `#name{}` | cookware | `#frying pan{}` |
| `~name{duration}` | timer | `~rest{1%hour}` |
| `@./Path/Recipe{}` | reference to another recipe | `@./Sauces/Green Sauce{}` |

Fractions work in quantities (`1/2` → `0.5`), and durations accept seconds,
minutes and hours, in English or Spanish (`{5 minutos}`, `{1%hora}`, `{30s}`).

## Running the checks

```bash
composer install
composer test    # vendor/bin/phpunit
composer stan    # vendor/bin/phpstan analyse --memory-limit=1G, level 8
composer lint    # vendor/bin/pint --test
```

The same three commands are the release gate: nothing is tagged until they
pass.

## Versioning

This package follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

The git tag is the source of truth for the released version: `composer.json`
carries no `version` field, and tags are written without a `v` prefix
(`1.0.0`, `1.1.0`, `2.0.0`). Composer resolves the version of this package from
those tags, so pin it in your project with a constraint such as
`"homeside/recipe-formats": "^1.0"` and let a new tag be the release.

## Support

Bugs and feature requests: <https://github.com/HomeSideApp/recipe-formats/issues>

## License

MIT.
