<?php

declare(strict_types=1);

namespace HomeSide\RecipeFormats;

/**
 * The canonical recipe a format produces.
 *
 * Every extractor returns one of these, so a caller maps a recipe once no
 * matter where it came from. It carries what a format can know about a recipe
 * and nothing else: no ids, no ownership, no storage paths, no product
 * matches. Those are decisions of the app that owns the recipe.
 *
 * @phpstan-type IngredientShape array{name?: string, quantity?: float|int|string|null, quantity_text?: string|null, unit?: string|null, preparation?: string|null, optional?: bool}
 * @phpstan-type StepShape array{description?: string, section?: string|null, timers?: array<int, TimerShape>}
 * @phpstan-type CookwareShape array{name?: string, quantity?: float|int|string|null, unit?: string|null}
 * @phpstan-type TimerShape array{name?: string|null, seconds?: float|int|string|null}
 * @phpstan-type DraftShape array{
 *     name: string,
 *     description?: string|null,
 *     servings?: int|string|null,
 *     yield_text?: string|null,
 *     prep_time_seconds?: int|string|null,
 *     cook_time_seconds?: int|string|null,
 *     total_time_seconds?: int|string|null,
 *     difficulty?: string|null,
 *     cuisine?: string|null,
 *     locale?: string|null,
 *     author?: string|null,
 *     source_url?: string|null,
 *     image_url?: string|null,
 *     collection_path?: string|null,
 *     tags?: array<int, string>,
 *     sections?: array<int, string|null>,
 *     ingredients?: array<int, IngredientShape>,
 *     steps?: array<int, StepShape>,
 *     cookware?: array<int, CookwareShape>,
 *     timers?: array<int, TimerShape>,
 *     warnings?: array<int, string>
 * }
 */
final readonly class RecipeDraft
{
    /**
     * @param  list<string>  $tags
     * @param  list<string>  $suitableForDiet
     * @param  list<string>  $sections
     * @param  list<Ingredient>  $ingredients
     * @param  list<Step>  $steps
     * @param  list<Cookware>  $cookware
     * @param  list<Timer>  $timers
     * @param  list<string>  $warnings
     */
    public function __construct(
        public string $name,
        public ?string $description = null,
        public ?int $servings = null,
        public ?string $yieldText = null,
        public ?int $prepSeconds = null,
        public ?int $cookSeconds = null,
        public ?int $totalSeconds = null,
        public ?string $difficulty = null,
        public ?string $cuisine = null,
        public ?string $locale = null,
        public ?string $author = null,
        public ?string $sourceUrl = null,
        public ?string $imageUrl = null,
        public ?string $collectionPath = null,
        public array $tags = [],
        public array $suitableForDiet = [],
        public array $sections = [],
        public array $ingredients = [],
        public array $steps = [],
        public array $cookware = [],
        public array $timers = [],
        public ?string $notes = null,
        public array $warnings = [],
    ) {}

    /**
     * Build a draft from the loose arrays a parser produces. Unknown keys are
     * ignored on purpose: a parser that learns a new field must not break a
     * caller that has not adopted it yet.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $ingredients = [];
        foreach ($data['ingredients'] ?? [] as $ingredient) {
            $ingredients[] = new Ingredient(
                name: (string) ($ingredient['name'] ?? ''),
                quantity: self::floatOrNull($ingredient['quantity'] ?? null),
                quantityText: self::stringOrNull($ingredient['quantity_text'] ?? null),
                unit: self::stringOrNull($ingredient['unit'] ?? null),
                preparation: self::stringOrNull($ingredient['preparation'] ?? null),
                optional: (bool) ($ingredient['optional'] ?? false),
            );
        }

        $steps = [];
        foreach ($data['steps'] ?? [] as $step) {
            $stepTimers = [];
            foreach ($step['timers'] ?? [] as $timer) {
                $stepTimers[] = new Timer(
                    name: self::stringOrNull($timer['name'] ?? null),
                    seconds: self::intOrNull($timer['seconds'] ?? null),
                );
            }

            $stepImages = array_values(array_filter(array_map(
                static fn (mixed $image): ?string => self::stringOrNull($image),
                is_array($step['images'] ?? null) ? $step['images'] : [],
            )));

            $steps[] = new Step(
                description: (string) ($step['description'] ?? ''),
                section: self::stringOrNull($step['section'] ?? null),
                timers: $stepTimers,
                images: $stepImages,
            );
        }

        $cookware = [];
        foreach ($data['cookware'] ?? [] as $item) {
            $cookware[] = new Cookware(
                name: (string) ($item['name'] ?? ''),
                quantity: self::floatOrNull($item['quantity'] ?? null),
                unit: self::stringOrNull($item['unit'] ?? null),
            );
        }

        $timers = [];
        foreach ($data['timers'] ?? [] as $timer) {
            $timers[] = new Timer(
                name: self::stringOrNull($timer['name'] ?? null),
                seconds: self::intOrNull($timer['seconds'] ?? null),
            );
        }

        return new self(
            name: (string) ($data['name'] ?? ''),
            description: self::stringOrNull($data['description'] ?? null),
            servings: self::intOrNull($data['servings'] ?? null),
            yieldText: self::stringOrNull($data['yield_text'] ?? null),
            prepSeconds: self::intOrNull($data['prep_time_seconds'] ?? null),
            cookSeconds: self::intOrNull($data['cook_time_seconds'] ?? null),
            totalSeconds: self::intOrNull($data['total_time_seconds'] ?? null),
            difficulty: self::stringOrNull($data['difficulty'] ?? null),
            cuisine: self::stringOrNull($data['cuisine'] ?? null),
            locale: self::stringOrNull($data['locale'] ?? null),
            author: self::stringOrNull($data['author'] ?? null),
            sourceUrl: self::stringOrNull($data['source_url'] ?? null),
            imageUrl: self::stringOrNull($data['image_url'] ?? null),
            collectionPath: self::stringOrNull($data['collection_path'] ?? null),
            tags: array_values(array_map(strval(...), $data['tags'] ?? [])),
            suitableForDiet: array_values(array_map(strval(...), $data['suitable_for_diet'] ?? [])),
            sections: array_values(array_filter(
                array_map(self::stringOrNull(...), $data['sections'] ?? []),
                static fn (?string $section): bool => $section !== null,
            )),
            ingredients: $ingredients,
            steps: $steps,
            cookware: $cookware,
            timers: $timers,
            notes: self::stringOrNull($data['notes'] ?? null),
            warnings: array_values(array_map(strval(...), $data['warnings'] ?? [])),
        );
    }

    /**
     * The plain array an app maps into its own model. Same keys both formats
     * use, so a caller never branches on where the recipe came from.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'description' => $this->description,
            'servings' => $this->servings,
            'yield_text' => $this->yieldText,
            'prep_time_seconds' => $this->prepSeconds,
            'cook_time_seconds' => $this->cookSeconds,
            'total_time_seconds' => $this->totalSeconds,
            'difficulty' => $this->difficulty,
            'cuisine' => $this->cuisine,
            'locale' => $this->locale,
            'author' => $this->author,
            'source_url' => $this->sourceUrl,
            'image_url' => $this->imageUrl,
            'collection_path' => $this->collectionPath,
            'tags' => $this->tags,
            'suitable_for_diet' => $this->suitableForDiet,
            'sections' => $this->sections,
            'ingredients' => array_map(static fn (Ingredient $i): array => $i->toArray(), $this->ingredients),
            'steps' => array_map(static fn (Step $s): array => $s->toArray(), $this->steps),
            'cookware' => array_map(static fn (Cookware $c): array => $c->toArray(), $this->cookware),
            'timers' => array_map(static fn (Timer $t): array => $t->toArray(), $this->timers),
            'notes' => $this->notes,
            'warnings' => $this->warnings,
        ];
    }

    /**
     * Parsers deal in strings: a quantity can arrive as `200`, `"200"` or
     * `"1/2"` already resolved. Anything unreadable is no quantity at all,
     * which is a legitimate state for an ingredient ("salt to taste").
     */
    public static function floatOrNull(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        if (is_string($value) && is_numeric(trim($value))) {
            return (float) trim($value);
        }

        return null;
    }

    public static function intOrNull(mixed $value): ?int
    {
        $float = self::floatOrNull($value);

        return $float === null ? null : (int) round($float);
    }

    public static function stringOrNull(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
