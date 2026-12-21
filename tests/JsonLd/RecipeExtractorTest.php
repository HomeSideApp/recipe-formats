<?php

declare(strict_types=1);

namespace HomeSide\RecipeFormats\Tests\JsonLd;

use HomeSide\RecipeFormats\JsonLd\RecipeExtractor;
use PHPUnit\Framework\TestCase;

/**
 * Sites publish schema.org in shapes that are incompatible with each other:
 * instructions as one string, as a list, or nested in HowToSection; the yield
 * as a number or as a phrase. This test pins the variants the app's importer
 * already supported, so moving it into the package does not change what gets
 * imported.
 */
final class RecipeExtractorTest extends TestCase
{
    public function test_a_complete_recipe_becomes_a_draft(): void
    {
        $draft = (new RecipeExtractor)->extract([
            '@type' => 'Recipe',
            'name' => 'Spanish omelette',
            'description' => 'The classic one',
            'author' => ['@type' => 'Person', 'name' => 'Grandma'],
            'image' => ['https://example.test/omelette.jpg'],
            'prepTime' => 'PT15M',
            'cookTime' => 'PT25M',
            'totalTime' => 'PT40M',
            'recipeYield' => '4 servings',
            'recipeCuisine' => 'Spanish',
            'inLanguage' => 'es-ES',
            'url' => 'https://example.test/recipe',
            'keywords' => 'classic, spanish',
            'recipeIngredient' => ['600 g potatoes', '5 eggs', 'salt to taste'],
            'recipeInstructions' => [
                ['@type' => 'HowToStep', 'text' => 'Peel the potatoes'],
                ['@type' => 'HowToStep', 'text' => 'Set the omelette'],
            ],
        ]);

        $this->assertSame('Spanish omelette', $draft->name);
        $this->assertSame('The classic one', $draft->description);
        $this->assertSame(900, $draft->prepSeconds);
        $this->assertSame(1500, $draft->cookSeconds);
        $this->assertSame(2400, $draft->totalSeconds);
        $this->assertSame(4, $draft->servings);
        $this->assertSame('4 servings', $draft->yieldText);
        $this->assertSame('Grandma', $draft->author);
        $this->assertSame('https://example.test/omelette.jpg', $draft->imageUrl);
        $this->assertSame('Spanish', $draft->cuisine);
        $this->assertSame('es-ES', $draft->locale);
        $this->assertSame(['classic', 'spanish'], $draft->tags);
        $this->assertCount(3, $draft->ingredients);
        $this->assertSame(600.0, $draft->ingredients[0]->quantity);
        $this->assertSame('potatoes', $draft->ingredients[0]->name);
        $this->assertSame('salt to taste', $draft->ingredients[2]->name);
        $this->assertCount(2, $draft->steps);
        $this->assertSame('Peel the potatoes', $draft->steps[0]->description);
    }

    public function test_how_to_sections_name_their_steps(): void
    {
        $draft = (new RecipeExtractor)->extract([
            'name' => 'Pies',
            'recipeInstructions' => [
                ['@type' => 'HowToSection', 'name' => 'Dough', 'itemListElement' => [
                    ['@type' => 'HowToStep', 'text' => 'Knead'],
                    ['@type' => 'HowToStep', 'text' => 'Rest'],
                ]],
                ['@type' => 'HowToSection', 'name' => 'Filling', 'itemListElement' => [
                    ['@type' => 'HowToStep', 'text' => 'Fry'],
                ]],
            ],
        ]);

        $this->assertCount(3, $draft->steps);
        $this->assertSame('Dough', $draft->steps[0]->section);
        $this->assertSame('Dough', $draft->steps[1]->section);
        $this->assertSame('Filling', $draft->steps[2]->section);
    }

    public function test_instructions_as_one_block_of_text_become_lines(): void
    {
        $draft = (new RecipeExtractor)->extract([
            'name' => 'Soup',
            'recipeInstructions' => "Chop the onion\n\nSweat without browning\nAdd water",
        ]);

        $this->assertSame(
            ['Chop the onion', 'Sweat without browning', 'Add water'],
            array_map(static fn ($step): string => $step->description, $draft->steps),
        );
    }

    public function test_a_numeric_yield_is_a_serving_count_and_a_phrase_is_kept(): void
    {
        $numeric = (new RecipeExtractor)->extract(['name' => 'Cake', 'recipeYield' => 8]);
        $phrase = (new RecipeExtractor)->extract(['name' => 'Cake', 'recipeYield' => 'one large tray']);
        $mixed = (new RecipeExtractor)->extract(['name' => 'Cake', 'recipeYield' => ['6', '6 servings']]);

        $this->assertSame(8, $numeric->servings);
        $this->assertNull($numeric->yieldText);

        $this->assertNull($phrase->servings);
        $this->assertSame('one large tray', $phrase->yieldText);

        $this->assertSame(6, $mixed->servings);
    }

    public function test_an_unparseable_duration_warns_instead_of_guessing(): void
    {
        $draft = (new RecipeExtractor)->extract([
            'name' => 'Stew',
            'prepTime' => 'an hour and a half',
        ]);

        $this->assertNull($draft->prepSeconds);
        $this->assertContains(RecipeExtractor::WARNING_INVALID_PREP_TIME, $draft->warnings);
    }

    public function test_a_missing_name_is_empty_and_only_a_broken_one_warns(): void
    {
        $missing = (new RecipeExtractor)->extract(['@type' => 'Recipe']);
        $broken = (new RecipeExtractor)->extract(['name' => ['not', 'a', 'single', 'string']]);

        $this->assertSame('', $missing->name);
        $this->assertNotContains(RecipeExtractor::WARNING_INVALID_NAME, $missing->warnings);

        $this->assertSame('', $broken->name);
        $this->assertContains(RecipeExtractor::WARNING_INVALID_NAME, $broken->warnings);
    }

    public function test_a_recipe_without_instructions_or_ingredients_is_still_a_draft(): void
    {
        $draft = (new RecipeExtractor)->extract(['name' => 'Just a name']);

        $this->assertSame('Just a name', $draft->name);
        $this->assertSame([], $draft->steps);
        $this->assertSame([], $draft->ingredients);
        $this->assertNull($draft->imageUrl);
    }

    public function test_steps_keep_one_or_more_images_from_image_and_image_object(): void
    {
        $draft = (new RecipeExtractor)->extract([
            'name' => 'Photos',
            'recipeInstructions' => [
                ['@type' => 'HowToStep', 'text' => 'One photo', 'image' => 'https://example.test/step-1.jpg'],
                [
                    '@type' => 'HowToStep',
                    'text' => 'Two photos',
                    'image' => [
                        'https://example.test/step-2a.jpg',
                        ['@type' => 'ImageObject', 'url' => 'https://example.test/step-2b.jpg'],
                    ],
                    'imageObject' => ['@type' => 'ImageObject', 'contentUrl' => 'https://example.test/step-2c.jpg'],
                ],
                ['@type' => 'HowToStep', 'text' => 'No photos'],
            ],
        ]);

        $this->assertSame(['https://example.test/step-1.jpg'], $draft->steps[0]->images);
        $this->assertSame([
            'https://example.test/step-2a.jpg',
            'https://example.test/step-2b.jpg',
            'https://example.test/step-2c.jpg',
        ], $draft->steps[1]->images);
        $this->assertSame([], $draft->steps[2]->images);
        $this->assertSame(['https://example.test/step-2a.jpg', 'https://example.test/step-2b.jpg', 'https://example.test/step-2c.jpg'], $draft->steps[1]->toArray()['images']);
    }
}
