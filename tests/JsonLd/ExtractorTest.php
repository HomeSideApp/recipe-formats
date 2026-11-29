<?php

namespace HomeSide\RecipeFormats\Tests\JsonLd;

use HomeSide\RecipeFormats\JsonLd\Extractor;
use PHPUnit\Framework\TestCase;

/**
 * El extractor saca los objetos Recipe de una página real: distintos sitios
 * publican JSON-LD de formas distintas, y este test fija cuáles se reconocen
 * antes de mover la clase a un paquete. Sin esto, cualquier reescritura del
 * DOM o del recorrido viaja a ciegas: hoy sólo lo cubre un test de feature que
 * mira el resultado final del importador.
 */
class ExtractorTest extends TestCase
{
    private function page(string $jsonLd): string
    {
        return '<html><head><script type="application/ld+json">'.$jsonLd.'</script></head><body></body></html>';
    }

    public function test_a_plain_recipe_object_is_extracted(): void
    {
        $html = $this->page((string) json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'Recipe',
            'name' => 'Tortilla',
            'recipeIngredient' => ['patatas', 'huevos'],
        ]));

        $recipes = (new Extractor)->extract($html);

        $this->assertCount(1, $recipes);
        $this->assertSame('Tortilla', $recipes[0]['name']);
    }

    public function test_a_recipe_inside_a_graph_is_extracted(): void
    {
        $html = $this->page((string) json_encode([
            '@context' => 'https://schema.org',
            '@graph' => [
                ['@type' => 'WebSite', 'name' => 'Blog de cocina'],
                ['@type' => 'Recipe', 'name' => 'Milanesas'],
            ],
        ]));

        $recipes = (new Extractor)->extract($html);

        $this->assertCount(1, $recipes);
        $this->assertSame('Milanesas', $recipes[0]['name']);
    }

    public function test_a_recipe_inside_a_webpage_container_is_extracted(): void
    {
        $html = $this->page((string) json_encode([
            '@type' => 'WebPage',
            'mainEntity' => ['@type' => ['Recipe', 'NewsArticle'], 'name' => 'Empanadas'],
        ]));

        $recipes = (new Extractor)->extract($html);

        $this->assertCount(1, $recipes);
        $this->assertSame('Empanadas', $recipes[0]['name']);
    }

    public function test_a_page_without_json_ld_yields_nothing(): void
    {
        $recipes = (new Extractor)->extract('<html><body><p>Sin receta</p></body></html>');

        $this->assertSame([], $recipes);
    }

    public function test_broken_json_is_skipped_instead_of_throwing(): void
    {
        $html = '<html><head>'
            .'<script type="application/ld+json">{ esto no es json }</script>'
            .'<script type="application/ld+json">'.(string) json_encode(['@type' => 'Recipe', 'name' => 'Buena']).'</script>'
            .'</head></html>';

        $recipes = (new Extractor)->extract($html);

        $this->assertCount(1, $recipes);
        $this->assertSame('Buena', $recipes[0]['name']);
    }

    public function test_the_types_of_every_block_are_listed_once(): void
    {
        $html = '<html><head>'
            .'<script type="application/ld+json">'.(string) json_encode(['@type' => ['Recipe', 'Thing']]).'</script>'
            .'<script type="application/ld+json">'.(string) json_encode([
                '@graph' => [['@type' => 'Recipe'], ['@type' => 'Organization']],
            ]).'</script>'
            .'</head></html>';

        $types = (new Extractor)->findJsonLdTypes($html);

        $this->assertSame(['Recipe', 'Thing', 'Organization'], $types);
    }
}
