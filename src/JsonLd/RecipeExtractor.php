<?php

declare(strict_types=1);

namespace HomeSide\RecipeFormats\JsonLd;

use HomeSide\RecipeFormats\Ingredient;
use HomeSide\RecipeFormats\RecipeDraft;
use HomeSide\RecipeFormats\Step;
use HomeSide\RecipeFormats\Support\DurationParser;
use HomeSide\RecipeFormats\Support\IngredientTextParser;

/**
 * Turns one schema.org Recipe object into the canonical draft.
 *
 * Publishers disagree about everything: instructions arrive as one string, as a
 * list of strings, as HowToStep objects or nested inside HowToSection, and the
 * yield can be a number or a phrase. This normalises all of it and reports
 * what it could not read as warning *codes*; the words shown to a user belong
 * to the app, which also has the raw value to quote.
 */
final class RecipeExtractor
{
    public const WARNING_INVALID_NAME = 'invalid_name';

    public const WARNING_INVALID_PREP_TIME = 'invalid_prep_time';

    public const WARNING_INVALID_COOK_TIME = 'invalid_cook_time';

    public const WARNING_INVALID_TOTAL_TIME = 'invalid_total_time';

    public function __construct(
        private readonly IngredientTextParser $ingredientParser = new IngredientTextParser,
        private readonly DurationParser $durationParser = new DurationParser,
    ) {}

    /** @param array<string, mixed> $jsonLd */
    public function extract(array $jsonLd): RecipeDraft
    {
        $warnings = [];

        $name = $jsonLd['name'] ?? '';

        if (! is_string($name)) {
            $warnings[] = self::WARNING_INVALID_NAME;
            $name = '';
        }

        [$servings, $yieldText] = $this->yield($jsonLd['recipeYield'] ?? null);

        return new RecipeDraft(
            name: $name,
            description: $this->stringOrNull($jsonLd['description'] ?? null),
            servings: $servings,
            yieldText: $yieldText,
            prepSeconds: $this->duration($jsonLd['prepTime'] ?? null, self::WARNING_INVALID_PREP_TIME, $warnings),
            cookSeconds: $this->duration($jsonLd['cookTime'] ?? null, self::WARNING_INVALID_COOK_TIME, $warnings),
            totalSeconds: $this->duration($jsonLd['totalTime'] ?? null, self::WARNING_INVALID_TOTAL_TIME, $warnings),
            cuisine: $this->stringOrNull($jsonLd['recipeCuisine'] ?? null),
            locale: $this->stringOrNull($jsonLd['inLanguage'] ?? null),
            author: $this->author($jsonLd['author'] ?? null),
            sourceUrl: $this->stringOrNull($jsonLd['url'] ?? null),
            imageUrl: $this->image($jsonLd['image'] ?? null),
            tags: $this->tags($jsonLd['keywords'] ?? null),
            suitableForDiet: $this->strings($jsonLd['suitableForDiet'] ?? null),
            sections: [],
            ingredients: $this->ingredients($jsonLd['recipeIngredient'] ?? null),
            steps: $this->steps($jsonLd['recipeInstructions'] ?? null),
            warnings: $warnings,
        );
    }

    /**
     * `recipeYield` is a number ("4"), a phrase ("4 servings") or a list of
     * both. The number is what the form needs; the phrase is kept verbatim so
     * "one large tray" does not become a serving count.
     *
     * @return array{?int, ?string}
     */
    private function yield(mixed $value): array
    {
        if (is_int($value) || is_float($value)) {
            return [(int) $value, null];
        }

        if (is_array($value)) {
            foreach ($value as $item) {
                [$servings, $text] = $this->yield($item);

                if ($servings !== null || $text !== null) {
                    return [$servings, $text];
                }
            }

            return [null, null];
        }

        if (! is_string($value) || trim($value) === '') {
            return [null, null];
        }

        $servings = preg_match('/(\d+)/', $value, $matches) === 1 ? (int) $matches[1] : null;

        return [$servings, trim($value)];
    }

    /**
     * @param  list<string>  $warnings
     */
    private function duration(mixed $value, string $warning, array &$warnings): ?int
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return $this->durationParser->parseIso8601($value);
        } catch (\InvalidArgumentException) {
            $warnings[] = $warning;

            return null;
        }
    }

    /** @return list<Ingredient> */
    private function ingredients(mixed $value): array
    {
        if (! is_array($value)) {
            $value = $value === null ? [] : [$value];
        }

        $ingredients = [];

        foreach ($value as $line) {
            if (! is_string($line) || trim($line) === '') {
                continue;
            }

            $parsed = $this->ingredientParser->parse($line);

            $ingredients[] = new Ingredient(
                name: (string) ($parsed['name'] ?: $parsed['original_text']),
                quantity: is_float($parsed['quantity'] ?? null) ? $parsed['quantity'] : null,
                quantityText: is_string($parsed['quantity_text'] ?? null) ? $parsed['quantity_text'] : null,
                unit: is_string($parsed['unit'] ?? null) ? $parsed['unit'] : null,
                preparation: is_string($parsed['preparation'] ?? null) ? $parsed['preparation'] : null,
            );
        }

        return $ingredients;
    }

    /**
     * Instructions come as text (split by line), a flat list, or a tree of
     * HowToSection and HowToStep. Sections are named on the step so the draft
     * stays a flat list the caller can group.
     *
     * @return list<Step>
     */
    private function steps(mixed $instructions): array
    {
        if (is_string($instructions)) {
            return array_values(array_map(
                static fn (string $line): Step => new Step(description: trim($line)),
                array_filter(explode("\n", $instructions), static fn (string $line): bool => trim($line) !== ''),
            ));
        }

        if (! is_array($instructions)) {
            return [];
        }

        $steps = [];

        foreach ($instructions as $instruction) {
            if (is_string($instruction)) {
                if (trim($instruction) !== '') {
                    $steps[] = new Step(description: trim($instruction));
                }

                continue;
            }

            if (! is_array($instruction)) {
                continue;
            }

            $type = is_string($instruction['@type'] ?? null) ? strtolower($instruction['@type']) : '';

            if (str_contains($type, 'section')) {
                $section = is_string($instruction['name'] ?? null) ? $instruction['name'] : null;
                $children = $instruction['itemListElement'] ?? $instruction['step'] ?? [];

                foreach (is_array($children) ? $children : [] as $child) {
                    $step = $this->step($child, $section);

                    if ($step !== null) {
                        $steps[] = $step;
                    }
                }

                continue;
            }

            $step = $this->step($instruction, null);

            if ($step !== null) {
                $steps[] = $step;
            }
        }

        return $steps;
    }

    private function step(mixed $value, ?string $section): ?Step
    {
        if (is_string($value)) {
            return trim($value) === '' ? null : new Step(description: trim($value), section: $section);
        }

        if (! is_array($value)) {
            return null;
        }

        $text = match (true) {
            is_string($value['text'] ?? null) => $value['text'],
            is_string($value['name'] ?? null) => $value['name'],
            default => '',
        };

        if (trim($text) === '') {
            return null;
        }

        return new Step(
            description: trim($text),
            section: $section,
            images: $this->images([
                $value['image'] ?? null,
                $value['imageObject'] ?? null,
            ]),
        );
    }

    /**
     * Collect every image URL a step declares (`image` and `imageObject`, either
     * a plain URL, an ImageObject or a list of both).
     *
     * @return list<string>
     */
    private function images(mixed $value): array
    {
        $urls = [];

        $collect = static function (mixed $item) use (&$collect, &$urls): void {
            if (is_string($item)) {
                if (filter_var($item, FILTER_VALIDATE_URL) !== false) {
                    $urls[] = $item;
                }

                return;
            }

            if (! is_array($item)) {
                return;
            }

            foreach (['url', 'contentUrl'] as $key) {
                if (is_string($item[$key] ?? null) && filter_var($item[$key], FILTER_VALIDATE_URL) !== false) {
                    $urls[] = $item[$key];
                }
            }

            foreach ($item as $child) {
                if (is_string($child) || is_array($child)) {
                    $collect($child);
                }
            }
        };

        foreach (is_array($value) ? $value : [$value] as $item) {
            $collect($item);
        }

        return array_values(array_unique($urls));
    }

    private function author(mixed $author): ?string
    {
        if (is_string($author)) {
            return $this->stringOrNull($author);
        }

        if (is_array($author)) {
            return $this->stringOrNull($author['name'] ?? null);
        }

        return null;
    }

    private function image(mixed $image): ?string
    {
        if (is_string($image) && filter_var($image, FILTER_VALIDATE_URL) !== false) {
            return $image;
        }

        if (! is_array($image)) {
            return null;
        }

        foreach ($image as $item) {
            if (is_string($item) && filter_var($item, FILTER_VALIDATE_URL) !== false) {
                return $item;
            }

            if (is_array($item) && is_string($item['contentUrl'] ?? null)) {
                return $item['contentUrl'];
            }
        }

        return null;
    }

    /** @return list<string> */
    private function tags(mixed $keywords): array
    {
        if (is_string($keywords)) {
            return array_values(array_filter(array_map('trim', explode(',', $keywords))));
        }

        if (! is_array($keywords)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (mixed $tag): string => is_string($tag) ? trim($tag) : '',
            $keywords,
        )));
    }

    /**
     * "GlutenFreeDiet" or a list of diets: carried through as it arrives, and
     * the app decides whether to show it or translate it.
     *
     * @return list<string>
     */
    private function strings(mixed $value): array
    {
        if (is_string($value)) {
            return trim($value) === '' ? [] : [$value];
        }

        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (mixed $item): string => is_string($item) ? trim($item) : '',
            $value,
        )));
    }

    private function stringOrNull(mixed $value): ?string
    {
        return RecipeDraft::stringOrNull($value);
    }
}
