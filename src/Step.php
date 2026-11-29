<?php

declare(strict_types=1);

namespace HomeSide\RecipeFormats;

/**
 * One step of a recipe, in the format's own wording. `section` is the heading
 * it belongs to when the format groups steps ("Para la salsa").
 */
final readonly class Step
{
    public function __construct(
        public string $description,
        public ?string $section = null,
    ) {}

    /** @return array{description: string, section: ?string} */
    public function toArray(): array
    {
        return ['description' => $this->description, 'section' => $this->section];
    }
}
