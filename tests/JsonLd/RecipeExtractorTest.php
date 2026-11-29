<?php

declare(strict_types=1);

namespace HomeSide\RecipeFormats\Tests\JsonLd;

use HomeSide\RecipeFormats\JsonLd\RecipeExtractor;
use PHPUnit\Framework\TestCase;

/**
 * Los sitios publican schema.org de formas incompatibles entre sí: instrucciones
 * como un texto, como lista, o anidadas en HowToSection; el rendimiento como
 * número o como frase. Este test fija las variantes que el importador de la app
 * ya soportaba, para que moverlo al paquete no cambie lo que se importa.
 */
final class RecipeExtractorTest extends TestCase
{
    public function test_a_complete_recipe_becomes_a_draft(): void
    {
        $draft = (new RecipeExtractor)->extract([
            '@type' => 'Recipe',
            'name' => 'Tortilla de patatas',
            'description' => 'La clásica',
            'author' => ['@type' => 'Person', 'name' => 'Abuela'],
            'image' => ['https://example.test/tortilla.jpg'],
            'prepTime' => 'PT15M',
            'cookTime' => 'PT25M',
            'totalTime' => 'PT40M',
            'recipeYield' => '4 porciones',
            'recipeCuisine' => 'Española',
            'inLanguage' => 'es-ES',
            'url' => 'https://example.test/receta',
            'keywords' => 'clásico, español',
            'recipeIngredient' => ['600 g de patatas', '5 huevos', 'sal a gusto'],
            'recipeInstructions' => [
                ['@type' => 'HowToStep', 'text' => 'Pelar las patatas'],
                ['@type' => 'HowToStep', 'text' => 'Cuajar la tortilla'],
            ],
        ]);

        $this->assertSame('Tortilla de patatas', $draft->name);
        $this->assertSame('La clásica', $draft->description);
        $this->assertSame(900, $draft->prepSeconds);
        $this->assertSame(1500, $draft->cookSeconds);
        $this->assertSame(2400, $draft->totalSeconds);
        $this->assertSame(4, $draft->servings);
        $this->assertSame('4 porciones', $draft->yieldText);
        $this->assertSame('Abuela', $draft->author);
        $this->assertSame('https://example.test/tortilla.jpg', $draft->imageUrl);
        $this->assertSame('Española', $draft->cuisine);
        $this->assertSame('es-ES', $draft->locale);
        $this->assertSame(['clásico', 'español'], $draft->tags);
        $this->assertCount(3, $draft->ingredients);
        $this->assertSame(600.0, $draft->ingredients[0]->quantity);
        $this->assertSame('patatas', $draft->ingredients[0]->name);
        $this->assertSame('sal a gusto', $draft->ingredients[2]->name);
        $this->assertCount(2, $draft->steps);
        $this->assertSame('Pelar las patatas', $draft->steps[0]->description);
    }

    public function test_how_to_sections_name_their_steps(): void
    {
        $draft = (new RecipeExtractor)->extract([
            'name' => 'Empanadas',
            'recipeInstructions' => [
                ['@type' => 'HowToSection', 'name' => 'Masa', 'itemListElement' => [
                    ['@type' => 'HowToStep', 'text' => 'Amasar'],
                    ['@type' => 'HowToStep', 'text' => 'Reposar'],
                ]],
                ['@type' => 'HowToSection', 'name' => 'Relleno', 'itemListElement' => [
                    ['@type' => 'HowToStep', 'text' => 'Sofreír'],
                ]],
            ],
        ]);

        $this->assertCount(3, $draft->steps);
        $this->assertSame('Masa', $draft->steps[0]->section);
        $this->assertSame('Masa', $draft->steps[1]->section);
        $this->assertSame('Relleno', $draft->steps[2]->section);
    }

    public function test_instructions_as_one_block_of_text_become_lines(): void
    {
        $draft = (new RecipeExtractor)->extract([
            'name' => 'Sopa',
            'recipeInstructions' => "Cortar la cebolla\n\nRehogar sin dorar\nAñadir agua",
        ]);

        $this->assertSame(
            ['Cortar la cebolla', 'Rehogar sin dorar', 'Añadir agua'],
            array_map(static fn ($step): string => $step->description, $draft->steps),
        );
    }

    public function test_a_numeric_yield_is_a_serving_count_and_a_phrase_is_kept(): void
    {
        $numeric = (new RecipeExtractor)->extract(['name' => 'Tarta', 'recipeYield' => 8]);
        $phrase = (new RecipeExtractor)->extract(['name' => 'Tarta', 'recipeYield' => 'una bandeja grande']);
        $mixed = (new RecipeExtractor)->extract(['name' => 'Tarta', 'recipeYield' => ['6', '6 raciones']]);

        $this->assertSame(8, $numeric->servings);
        $this->assertNull($numeric->yieldText);

        $this->assertNull($phrase->servings);
        $this->assertSame('una bandeja grande', $phrase->yieldText);

        $this->assertSame(6, $mixed->servings);
    }

    public function test_an_unparseable_duration_warns_instead_of_guessing(): void
    {
        $draft = (new RecipeExtractor)->extract([
            'name' => 'Guiso',
            'prepTime' => 'una hora y media',
        ]);

        $this->assertNull($draft->prepSeconds);
        $this->assertContains(RecipeExtractor::WARNING_INVALID_PREP_TIME, $draft->warnings);
    }

    public function test_a_missing_name_is_empty_and_only_a_broken_one_warns(): void
    {
        $missing = (new RecipeExtractor)->extract(['@type' => 'Recipe']);
        $broken = (new RecipeExtractor)->extract(['name' => ['no', 'es', 'un', 'nombre']]);

        $this->assertSame('', $missing->name);
        $this->assertNotContains(RecipeExtractor::WARNING_INVALID_NAME, $missing->warnings);

        $this->assertSame('', $broken->name);
        $this->assertContains(RecipeExtractor::WARNING_INVALID_NAME, $broken->warnings);
    }

    public function test_a_recipe_without_instructions_or_ingredients_is_still_a_draft(): void
    {
        $draft = (new RecipeExtractor)->extract(['name' => 'Solo un nombre']);

        $this->assertSame('Solo un nombre', $draft->name);
        $this->assertSame([], $draft->steps);
        $this->assertSame([], $draft->ingredients);
        $this->assertNull($draft->imageUrl);
    }
}
