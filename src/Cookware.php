<?php

declare(strict_types=1);

namespace HomeSide\RecipeFormats;

/**
 * A tool the recipe uses. It can carry an amount ("two frying pans"), which is
 * why it is not a plain string.
 */
final readonly class Cookware
{
    public function __construct(
        public string $name,
        public ?float $quantity = null,
        public ?string $unit = null,
    ) {}

    /** @return array{name: string, quantity: ?float, unit: ?string} */
    public function toArray(): array
    {
        return ['name' => $this->name, 'quantity' => $this->quantity, 'unit' => $this->unit];
    }
}
