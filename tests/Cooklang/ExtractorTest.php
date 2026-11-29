<?php

declare(strict_types=1);

namespace HomeSide\RecipeFormats\Tests\Cooklang;

use HomeSide\RecipeFormats\Cooklang\Extractor;
use PHPUnit\Framework\TestCase;

/**
 * Un documento Cooklang tiene tres cosas a la vez: texto que el usuario lee,
 * referencias que significan "esta receta usa esto", y metadatos en el front
 * matter. El extractor las separa sin tocar el texto, y este test fija las
 * variantes que el importador de la app ya soportaba.
 */
final class ExtractorTest extends TestCase
{
    public function test_front_matter_becomes_the_recipe_metadata(): void
    {
        $draft = (new Extractor)->extract(<<<'COOKLANG'
---
title: Tortilla de patatas
description: La clásica
servings: 4
prep time: 15 minutos
cook time: 25 minutos
difficulty: easy
cuisine: Española
locale: es-ES
author: Abuela
source: https://example.test/tortilla
collection: Clásicos
tags: [huevo, patata]
---

Pochar la cebolla.
COOKLANG);

        $this->assertSame('Tortilla de patatas', $draft->name);
        $this->assertSame('La clásica', $draft->description);
        $this->assertSame(4, $draft->servings);
        $this->assertSame(900, $draft->prepSeconds);
        $this->assertSame(1500, $draft->cookSeconds);
        $this->assertSame('easy', $draft->difficulty);
        $this->assertSame('Española', $draft->cuisine);
        $this->assertSame('es-ES', $draft->locale);
        $this->assertSame('Abuela', $draft->author);
        $this->assertSame('https://example.test/tortilla', $draft->sourceUrl);
        $this->assertSame('Clásicos', $draft->collectionPath);
        $this->assertSame(['huevo', 'patata'], $draft->tags);
    }

    public function test_a_step_keeps_its_syntax_and_names_what_it_uses(): void
    {
        $draft = (new Extractor)->extract(<<<'COOKLANG'
Calentar @aceite de oliva{250%ml} en la #sartén{} y cuajar ~{4%minutos}.

Batir @huevos{5%unidades} con @sal{1%cdta}.
COOKLANG);

        $this->assertCount(2, $draft->steps);
        $this->assertSame(
            'Calentar @aceite de oliva{250%ml} en la #sartén{} y cuajar ~{4%minutos}.',
            $draft->steps[0]->description,
        );

        $this->assertSame(['aceite de oliva', 'huevos', 'sal'], array_map(
            static fn ($ingredient): string => $ingredient->name,
            $draft->ingredients,
        ));
        $this->assertSame(250.0, $draft->ingredients[0]->quantity);
        $this->assertSame('ml', $draft->ingredients[0]->unit);
        $this->assertCount(1, $draft->cookware);
        $this->assertSame('sartén', $draft->cookware[0]->name);
    }

    public function test_a_repeated_ingredient_is_listed_once(): void
    {
        $draft = (new Extractor)->extract(<<<'COOKLANG'
Añadir @sal{1%cdta}.

Rectificar de @sal.
COOKLANG);

        $this->assertCount(1, $draft->ingredients);
        $this->assertSame(1.0, $draft->ingredients[0]->quantity);
    }

    public function test_timers_belong_to_the_step_that_mentions_them(): void
    {
        $draft = (new Extractor)->extract(<<<'COOKLANG'
Reposar ~{10%minutos}.

Cuajar ~cuajado{4%minutos}.
COOKLANG);

        $this->assertCount(1, $draft->steps[0]->timers);
        $this->assertNull($draft->steps[0]->timers[0]->name);
        $this->assertSame(600, $draft->steps[0]->timers[0]->seconds);

        $this->assertSame('cuajado', $draft->steps[1]->timers[0]->name);
        $this->assertSame(240, $draft->steps[1]->timers[0]->seconds);
    }

    public function test_sections_name_the_steps_that_follow_them(): void
    {
        $draft = (new Extractor)->extract(<<<'COOKLANG'
== Masa ==

Amasar.

== Relleno ==

Sofreír.
COOKLANG);

        $this->assertSame(['Masa', 'Relleno'], $draft->sections);
        $this->assertSame('Masa', $draft->steps[0]->section);
        $this->assertSame('Relleno', $draft->steps[1]->section);
    }

    public function test_notes_and_comments_are_kept_apart_from_steps(): void
    {
        $draft = (new Extractor)->extract(<<<'COOKLANG'
Mezclar todo.

> Se puede hacer el día anterior.

[- esto es un comentario -]

Servir.
COOKLANG);

        $this->assertCount(2, $draft->steps);
        $this->assertSame('Se puede hacer el día anterior.', $draft->notes);
        $this->assertSame('Servir.', $draft->steps[1]->description);
    }

    public function test_a_line_ending_in_a_backslash_continues_the_same_step(): void
    {
        $draft = (new Extractor)->extract(<<<'COOKLANG'
Cortar la cebolla \
y pocharla despacio.
COOKLANG);

        $this->assertCount(1, $draft->steps);
        $this->assertStringContainsString('Cortar la cebolla', $draft->steps[0]->description);
        $this->assertStringContainsString('y pocharla despacio', $draft->steps[0]->description);
    }

    public function test_an_unreadable_time_warns_instead_of_failing_the_import(): void
    {
        $draft = (new Extractor)->extract(<<<'COOKLANG'
---
title: Guiso
prep time: lo que tardes
---

Cocinar.
COOKLANG);

        $this->assertSame('Guiso', $draft->name);
        $this->assertNull($draft->prepSeconds);
        $this->assertContains(Extractor::WARNING_INVALID_PREP_TIME, $draft->warnings);
    }

    public function test_a_document_without_front_matter_is_still_a_recipe(): void
    {
        $draft = (new Extractor)->extract('Solo un paso @agua{1%l}.');

        $this->assertSame('', $draft->name);
        $this->assertCount(1, $draft->steps);
        $this->assertSame('agua', $draft->ingredients[0]->name);
    }
}
