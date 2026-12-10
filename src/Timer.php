<?php

declare(strict_types=1);

namespace HomeSide\RecipeFormats;

/**
 * A time the cook has to watch, already in seconds: the format's syntax (an
 * ISO 8601 duration, a Cooklang `~name{5%minutes}`) is its own business.
 */
final readonly class Timer
{
    public function __construct(
        public ?string $name = null,
        public ?int $seconds = null,
    ) {}

    /** @return array{name: ?string, seconds: ?int} */
    public function toArray(): array
    {
        return ['name' => $this->name, 'seconds' => $this->seconds];
    }
}
