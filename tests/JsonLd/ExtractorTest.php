<?php

namespace HomeSide\RecipeFormats\Tests\JsonLd;

use HomeSide\RecipeFormats\JsonLd\Extractor;
use PHPUnit\Framework\TestCase;

/**
 * The extractor pulls Recipe objects out of a real page: different sites
 * publish JSON-LD in different shapes, and this test pins which ones are
 * recognised before moving the class into a package. Without it, any rewrite of
 * the DOM or of the traversal travels blind: today only a feature test that
 * looks at the importer's final result covers it.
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
            'name' => 'Omelette',
            'recipeIngredient' => ['potatoes', 'eggs'],
        ]));

        $recipes = (new Extractor)->extract($html);

        $this->assertCount(1, $recipes);
        $this->assertSame('Omelette', $recipes[0]['name']);
    }

    public function test_a_recipe_inside_a_graph_is_extracted(): void
    {
        $html = $this->page((string) json_encode([
            '@context' => 'https://schema.org',
            '@graph' => [
                ['@type' => 'WebSite', 'name' => 'Cooking blog'],
                ['@type' => 'Recipe', 'name' => 'Cutlets'],
            ],
        ]));

        $recipes = (new Extractor)->extract($html);

        $this->assertCount(1, $recipes);
        $this->assertSame('Cutlets', $recipes[0]['name']);
    }

    public function test_a_recipe_inside_a_webpage_container_is_extracted(): void
    {
        $html = $this->page((string) json_encode([
            '@type' => 'WebPage',
            'mainEntity' => ['@type' => ['Recipe', 'NewsArticle'], 'name' => 'Pies'],
        ]));

        $recipes = (new Extractor)->extract($html);

        $this->assertCount(1, $recipes);
        $this->assertSame('Pies', $recipes[0]['name']);
    }

    public function test_a_page_without_json_ld_yields_nothing(): void
    {
        $recipes = (new Extractor)->extract('<html><body><p>No recipe</p></body></html>');

        $this->assertSame([], $recipes);
    }

    public function test_broken_json_is_skipped_instead_of_throwing(): void
    {
        $html = '<html><head>'
            .'<script type="application/ld+json">{ this is not json }</script>'
            .'<script type="application/ld+json">'.(string) json_encode(['@type' => 'Recipe', 'name' => 'A good one']).'</script>'
            .'</head></html>';

        $recipes = (new Extractor)->extract($html);

        $this->assertCount(1, $recipes);
        $this->assertSame('A good one', $recipes[0]['name']);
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
