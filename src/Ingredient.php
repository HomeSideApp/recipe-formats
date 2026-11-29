<?php

declare(strict_types=1);

namespace HomeSide\RecipeFormats;

/**
 * One ingredient as a format can describe it: what it is, how much, and how it
 * arrives. `quantity` is null when the source says "a handful" or "to taste",
 * which is why the raw text is not kept here: each format keeps its own syntax.
 */
final readonly class Ingredient
{
    public function __construct(
        public string $name,
        public ?float $quantity = null,
        public ?string $unit = null,
        public ?string $preparation = null,
        public bool $optional = false,
    ) {}

    /** @return array{name: string, quantity: ?float, unit: ?string, preparation: ?string, optional: bool} */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'quantity' => $this->quantity,
            'unit' => $this->unit,
            'preparation' => $this->preparation,
            'optional' => $this->optional,
        ];
    }
}
