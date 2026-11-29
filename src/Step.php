<?php

declare(strict_types=1);

namespace HomeSide\RecipeFormats;

/**
 * One step of a recipe, in the format's own wording. `section` is the heading
 * it belongs to when the format groups steps ("Para la salsa"), and `timers`
 * are the times that step asks the cook to watch, because a timer belongs to
 * the step that mentions it, not to the recipe.
 */
final readonly class Step
{
    /**
     * @param  list<Timer>  $timers
     */
    public function __construct(
        public string $description,
        public ?string $section = null,
        public array $timers = [],
    ) {}

    /** @return array{description: string, section: ?string, timers: list<array{name: ?string, seconds: ?int}>} */
    public function toArray(): array
    {
        return [
            'description' => $this->description,
            'section' => $this->section,
            'timers' => array_map(static fn (Timer $timer): array => $timer->toArray(), $this->timers),
        ];
    }
}
