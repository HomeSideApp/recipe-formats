<?php

declare(strict_types=1);

namespace HomeSide\RecipeFormats\Tests;

use HomeSide\RecipeFormats\RecipeDraft;
use PHPUnit\Framework\TestCase;

/**
 * The canonical shape is the contract between a format and the app: if it
 * changes shape by accident, both importers lie the same way. These tests pin
 * the round trip, the normalisation of what arrives as text and the tolerance
 * for fields the parser does not know yet.
 */
final class RecipeDraftTest extends TestCase
{
    public function test_a_loose_parser_array_becomes_a_typed_draft(): void
    {
        $draft = RecipeDraft::fromArray([
            'name' => 'Spanish omelette',
            'description' => 'The usual one',
            'servings' => '4',
            'prep_time_seconds' => '900',
            'cook_time_seconds' => '1500.4',
            'difficulty' => 'medium',
            'tags' => ['classic', 'spanish'],
            'ingredients' => [
                ['name' => 'potatoes', 'quantity' => '600', 'unit' => 'g'],
                ['name' => 'salt', 'quantity' => null, 'unit' => null, 'optional' => true],
            ],
            'steps' => [
                ['description' => 'Peel and slice', 'section' => 'Base'],
                ['description' => 'Set'],
            ],
            'cookware' => [['name' => 'frying pan', 'quantity' => 1, 'unit' => null]],
            'timers' => [['name' => 'setting', 'seconds' => '240']],
        ]);

        $this->assertSame('Spanish omelette', $draft->name);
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
            'name' => 'Cake',
            'field_that_does_not_exist' => 'whatever',
            'ingredients' => [['name' => 'flour', 'new_hint' => true]],
        ]);

        $this->assertSame('Cake', $draft->name);
        $this->assertSame('flour', $draft->ingredients[0]->name);
    }

    public function test_blank_strings_are_absence_and_not_empty_text(): void
    {
        $draft = RecipeDraft::fromArray([
            'name' => 'Soup',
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
            'name' => 'Pies',
            'servings' => 12,
            'tags' => ['oven'],
            'sections' => ['Dough', 'Filling'],
            'ingredients' => [['name' => 'flour', 'quantity' => 500, 'unit' => 'g']],
            'steps' => [['description' => 'Knead', 'section' => 'Dough']],
            'timers' => [['name' => null, 'seconds' => 300]],
            'warnings' => ['No cooking times'],
        ]);

        $again = RecipeDraft::fromArray($original->toArray());

        $this->assertSame($original->toArray(), $again->toArray());
    }

    public function test_an_ingredient_without_a_quantity_is_legitimate(): void
    {
        $draft = RecipeDraft::fromArray([
            'name' => 'Salad',
            'ingredients' => [['name' => 'salt to taste']],
        ]);

        $this->assertSame('salt to taste', $draft->ingredients[0]->name);
        $this->assertNull($draft->ingredients[0]->quantity);
        $this->assertNull($draft->ingredients[0]->unit);
    }

    public function test_step_images_survive_the_array_round_trip(): void
    {
        $draft = RecipeDraft::fromArray([
            'name' => 'Soup',
            'steps' => [[
                'description' => 'Boil',
                'images' => ['https://example.test/a.jpg', 'https://example.test/b.jpg'],
            ]],
        ]);

        $this->assertSame(['https://example.test/a.jpg', 'https://example.test/b.jpg'], $draft->steps[0]->images);
        $this->assertSame(['https://example.test/a.jpg', 'https://example.test/b.jpg'], RecipeDraft::fromArray($draft->toArray())->steps[0]->images);
    }
}
