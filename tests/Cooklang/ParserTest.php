<?php

namespace HomeSide\RecipeFormats\Tests\Cooklang;

use HomeSide\RecipeFormats\Cooklang\Parser;
use PHPUnit\Framework\TestCase;

class ParserTest extends TestCase
{
    public function test_it_parses_ordered_segments_from_a_single_source(): void
    {
        $parser = new Parser;
        $text = 'Heat @oil{2%tablespoons} in the #pan for ~preheat{5 minutes}.';

        $segments = $parser->parseSegments($text);

        $this->assertSame(['ingredient', 'cookware', 'timer'], array_column($segments, 'type'));
        $this->assertSame(['oil', 'pan', 'preheat'], array_column($segments, 'content'));
        $this->assertSame(2.0, $segments[0]['quantity']);
        $this->assertSame('tablespoons', $segments[0]['unit']);
        $this->assertSame(300, $segments[2]['duration_seconds']);
        $this->assertSame(
            'Heat oil in the pan for (5 minutes).',
            $parser->toDisplayText($text),
        );
    }

    public function test_derived_parsers_use_the_shared_segments(): void
    {
        $parser = new Parser;
        $text = 'Mix @brown sugar{1/2%cup} in #large bowl{} for ~rest{1%hour}.';

        $this->assertSame('brown sugar', $parser->parseIngredients($text)[0]['name']);
        $this->assertSame(0.5, $parser->parseIngredients($text)[0]['quantity']);
        $this->assertSame('large bowl', $parser->parseCookware($text)[0]['name']);
        $this->assertSame(3600, $parser->parseTimers($text)[0]['duration_seconds']);
    }

    public function test_it_distinguishes_recipe_references_from_ingredients(): void
    {
        $parser = new Parser;
        $text = 'Serve with @./Sauces/Green Sauce{} and @bread{2%slices}.';

        $segments = $parser->parseSegments($text);

        $this->assertSame(['recipe', 'ingredient'], array_column($segments, 'type'));
        $this->assertSame('./Sauces/Green Sauce', $segments[0]['content']);
        $this->assertSame([], $parser->parseIngredients('@./Sauces/Green Sauce{}'));
        $this->assertSame('./Sauces/Green Sauce', $parser->parseRecipeReferences($text)[0]['path']);
    }
}
