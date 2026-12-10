<?php

declare(strict_types=1);

namespace HomeSide\RecipeFormats\Tests\Cooklang;

use HomeSide\RecipeFormats\Cooklang\Extractor;
use PHPUnit\Framework\TestCase;

/**
 * A Cooklang document holds three things at once: the text the user reads,
 * references that mean "this recipe uses this", and metadata in the front
 * matter. The extractor separates them without touching the text, and this test
 * pins the variants the app's importer already supported.
 */
final class ExtractorTest extends TestCase
{
    public function test_front_matter_becomes_the_recipe_metadata(): void
    {
        $draft = (new Extractor)->extract(<<<'COOKLANG'
---
title: Spanish omelette
description: The classic one
servings: 4
prep time: 15 minutes
cook time: 25 minutes
difficulty: easy
cuisine: Spanish
locale: es-ES
author: Grandma
source: https://example.test/omelette
collection: Classics
tags: [egg, potato]
---

Poach the onion.
COOKLANG);

        $this->assertSame('Spanish omelette', $draft->name);
        $this->assertSame('The classic one', $draft->description);
        $this->assertSame(4, $draft->servings);
        $this->assertSame(900, $draft->prepSeconds);
        $this->assertSame(1500, $draft->cookSeconds);
        $this->assertSame('easy', $draft->difficulty);
        $this->assertSame('Spanish', $draft->cuisine);
        $this->assertSame('es-ES', $draft->locale);
        $this->assertSame('Grandma', $draft->author);
        $this->assertSame('https://example.test/omelette', $draft->sourceUrl);
        $this->assertSame('Classics', $draft->collectionPath);
        $this->assertSame(['egg', 'potato'], $draft->tags);
    }

    public function test_a_step_keeps_its_syntax_and_names_what_it_uses(): void
    {
        $draft = (new Extractor)->extract(<<<'COOKLANG'
Heat @olive oil{250%ml} in the #frying pan{} and set ~{4%minutes}.

Beat @eggs{5%units} with @salt{1%tsp}.
COOKLANG);

        $this->assertCount(2, $draft->steps);
        $this->assertSame(
            'Heat @olive oil{250%ml} in the #frying pan{} and set ~{4%minutes}.',
            $draft->steps[0]->description,
        );

        $this->assertSame(['olive oil', 'eggs', 'salt'], array_map(
            static fn ($ingredient): string => $ingredient->name,
            $draft->ingredients,
        ));
        $this->assertSame(250.0, $draft->ingredients[0]->quantity);
        $this->assertSame('ml', $draft->ingredients[0]->unit);
        $this->assertCount(1, $draft->cookware);
        $this->assertSame('frying pan', $draft->cookware[0]->name);
    }

    public function test_a_repeated_ingredient_is_listed_once(): void
    {
        $draft = (new Extractor)->extract(<<<'COOKLANG'
Add @salt{1%tsp}.

Season with @salt.
COOKLANG);

        $this->assertCount(1, $draft->ingredients);
        $this->assertSame(1.0, $draft->ingredients[0]->quantity);
    }

    public function test_timers_belong_to_the_step_that_mentions_them(): void
    {
        $draft = (new Extractor)->extract(<<<'COOKLANG'
Rest ~{10%minutes}.

Set ~setting{4%minutes}.
COOKLANG);

        $this->assertCount(1, $draft->steps[0]->timers);
        $this->assertNull($draft->steps[0]->timers[0]->name);
        $this->assertSame(600, $draft->steps[0]->timers[0]->seconds);

        $this->assertSame('setting', $draft->steps[1]->timers[0]->name);
        $this->assertSame(240, $draft->steps[1]->timers[0]->seconds);
    }

    public function test_sections_name_the_steps_that_follow_them(): void
    {
        $draft = (new Extractor)->extract(<<<'COOKLANG'
== Dough ==

Knead.

== Filling ==

Fry.
COOKLANG);

        $this->assertSame(['Dough', 'Filling'], $draft->sections);
        $this->assertSame('Dough', $draft->steps[0]->section);
        $this->assertSame('Filling', $draft->steps[1]->section);
    }

    public function test_notes_and_comments_are_kept_apart_from_steps(): void
    {
        $draft = (new Extractor)->extract(<<<'COOKLANG'
Mix everything.

> It can be made the day before.

[- this is a comment -]

Serve.
COOKLANG);

        $this->assertCount(2, $draft->steps);
        $this->assertSame('It can be made the day before.', $draft->notes);
        $this->assertSame('Serve.', $draft->steps[1]->description);
    }

    public function test_a_line_ending_in_a_backslash_continues_the_same_step(): void
    {
        $draft = (new Extractor)->extract(<<<'COOKLANG'
Chop the onion \
and sweat it slowly.
COOKLANG);

        $this->assertCount(1, $draft->steps);
        $this->assertStringContainsString('Chop the onion', $draft->steps[0]->description);
        $this->assertStringContainsString('and sweat it slowly', $draft->steps[0]->description);
    }

    public function test_an_unreadable_time_warns_instead_of_failing_the_import(): void
    {
        $draft = (new Extractor)->extract(<<<'COOKLANG'
---
title: Stew
prep time: as long as it takes
---

Cook.
COOKLANG);

        $this->assertSame('Stew', $draft->name);
        $this->assertNull($draft->prepSeconds);
        $this->assertContains(Extractor::WARNING_INVALID_PREP_TIME, $draft->warnings);
    }

    public function test_a_document_without_front_matter_is_still_a_recipe(): void
    {
        $draft = (new Extractor)->extract('Just one step @water{1%l}.');

        $this->assertSame('', $draft->name);
        $this->assertCount(1, $draft->steps);
        $this->assertSame('water', $draft->ingredients[0]->name);
    }
}
