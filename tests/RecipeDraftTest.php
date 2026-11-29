<?php

declare(strict_types=1);

namespace HomeSide\RecipeFormats\Tests;

use HomeSide\RecipeFormats\RecipeDraft;
use PHPUnit\Framework\TestCase;

/**
 * La forma canónica es el contrato entre un formato y la app: si cambia de
 * forma sin querer, los dos importadores mienten igual. Estos tests fijan el
 * ida y vuelta, la normalización de lo que llega como texto y la tolerancia a
 * campos que el parser todavía no conoce.
 */
final class RecipeDraftTest extends TestCase
{
    public function test_a_loose_parser_array_becomes_a_typed_draft(): void
    {
        $draft = RecipeDraft::fromArray([
            'name' => 'Tortilla de patatas',
            'description' => 'La de siempre',
            'servings' => '4',
            'prep_time_seconds' => '900',
            'cook_time_seconds' => '1500.4',
            'difficulty' => 'medium',
            'tags' => ['clásico', 'español'],
            'ingredients' => [
                ['name' => 'patatas', 'quantity' => '600', 'unit' => 'g'],
                ['name' => 'sal', 'quantity' => null, 'unit' => null, 'optional' => true],
            ],
            'steps' => [
                ['description' => 'Pelar y cortar', 'section' => 'Base'],
                ['description' => 'Cuajar'],
            ],
            'cookware' => [['name' => 'sartén', 'quantity' => 1, 'unit' => null]],
            'timers' => [['name' => 'cuajado', 'seconds' => '240']],
        ]);

        $this->assertSame('Tortilla de patatas', $draft->name);
        $this->assertSame(4, $draft->servings);
        $this->assertSame(900, $draft->prepSeconds);
        $this->assertSame(1500, $draft->cookSeconds);
        $this->assertCount(2, $draft->ingredients);
        $this->assertSame(600.0, $draft->ingredients[0]->quantity);
        $this->assertNull($draft->ingredients[1]->quantity);
        $this->assertTrue($draft->ingredients[1]->optional);
        $this->assertSame('Base', $draft->steps[0]->section);
        $this->assertNull($draft->steps[1]->section);
        $this->assertSame(240, $draft->timers[0]->seconds);
    }

    public function test_unknown_keys_are_ignored_instead_of_breaking(): void
    {
        $draft = RecipeDraft::fromArray([
            'name' => 'Tarta',
            'campo_que_no_existe' => 'lo que sea',
            'ingredients' => [['name' => 'harina', 'nueva_pista' => true]],
        ]);

        $this->assertSame('Tarta', $draft->name);
        $this->assertSame('harina', $draft->ingredients[0]->name);
    }

    public function test_blank_strings_are_absence_and_not_empty_text(): void
    {
        $draft = RecipeDraft::fromArray([
            'name' => 'Sopa',
            'description' => '   ',
            'difficulty' => '',
            'author' => null,
        ]);

        $this->assertNull($draft->description);
        $this->assertNull($draft->difficulty);
        $this->assertNull($draft->author);
    }

    public function test_the_round_trip_is_stable(): void
    {
        $original = RecipeDraft::fromArray([
            'name' => 'Empanadas',
            'servings' => 12,
            'tags' => ['horno'],
            'sections' => ['Masa', 'Relleno'],
            'ingredients' => [['name' => 'harina', 'quantity' => 500, 'unit' => 'g']],
            'steps' => [['description' => 'Amasar', 'section' => 'Masa']],
            'timers' => [['name' => null, 'seconds' => 300]],
            'warnings' => ['Sin tiempos de cocción'],
        ]);

        $again = RecipeDraft::fromArray($original->toArray());

        $this->assertSame($original->toArray(), $again->toArray());
    }

    public function test_an_ingredient_without_a_quantity_is_legitimate(): void
    {
        $draft = RecipeDraft::fromArray([
            'name' => 'Ensalada',
            'ingredients' => [['name' => 'sal a gusto']],
        ]);

        $this->assertSame('sal a gusto', $draft->ingredients[0]->name);
        $this->assertNull($draft->ingredients[0]->quantity);
        $this->assertNull($draft->ingredients[0]->unit);
    }
}
