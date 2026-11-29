<?php

namespace HomeSide\RecipeFormats\Tests\Support;

use HomeSide\RecipeFormats\Support\IngredientTextParser;
use PHPUnit\Framework\TestCase;

/**
 * Esta clase traduce una línea de ingrediente escrita a mano ("200 g de arroz
 * bomba") a las tres piezas que el importador guarda. Hasta ahora sólo se
 * ejercitaba de refilón desde el test del importador de Cooklang, así que sus
 * propias reglas no estaban fijadas en ningún lado: se fijan acá antes de
 * moverla a un paquete.
 */
class IngredientTextParserTest extends TestCase
{
    /** @return array<string, mixed> */
    private function parse(string $text): array
    {
        return (new IngredientTextParser)->parse($text);
    }

    public function test_a_quantity_unit_and_name_are_separated(): void
    {
        $parsed = $this->parse('200 g de arroz bomba');

        $this->assertSame(200.0, $parsed['quantity']);
        $this->assertSame('g', $parsed['unit']);
        $this->assertSame('arroz bomba', $parsed['name']);
        $this->assertNull($parsed['preparation']);
    }

    public function test_the_unit_does_not_need_the_word_de(): void
    {
        $parsed = $this->parse('2 cucharadas aceite de oliva');

        $this->assertSame(2.0, $parsed['quantity']);
        $this->assertSame('cucharadas', $parsed['unit']);
        $this->assertSame('aceite de oliva', $parsed['name']);
    }

    public function test_fractions_survive_as_a_number(): void
    {
        $this->assertSame(0.5, $this->parse('1/2 taza de leche')['quantity']);
        $this->assertSame(1.5, $this->parse('1.5 kg de patatas')['quantity']);
    }

    public function test_a_preparation_after_the_comma_is_split_off_when_a_unit_is_present(): void
    {
        $parsed = $this->parse('2 unidades de cebollas, picados finamente');

        $this->assertSame(2.0, $parsed['quantity']);
        $this->assertSame('unidades', $parsed['unit']);
        $this->assertSame('cebollas', $parsed['name']);
        $this->assertSame('picados finamente', $parsed['preparation']);
    }

    public function test_a_feminine_preparation_is_split_off_too(): void
    {
        $parsed = $this->parse('2 unidades de cebollas, picadas finamente');

        $this->assertSame('cebollas', $parsed['name']);
        $this->assertSame('picadas finamente', $parsed['preparation']);
    }

    /**
     * "2 cebollas" es una cantidad sin unidad, y es la forma más común en las
     * recetas de casa. Antes la línea entera quedaba como texto libre y el
     * formulario mostraba el número dentro del nombre del ingrediente.
     */
    public function test_a_count_without_a_known_unit_is_still_a_quantity(): void
    {
        $parsed = $this->parse('2 cebollas grandes');

        $this->assertSame(2.0, $parsed['quantity']);
        $this->assertNull($parsed['unit']);
        $this->assertSame('cebollas grandes', $parsed['name']);
    }

    public function test_a_line_without_a_parseable_amount_keeps_the_whole_text(): void
    {
        $parsed = $this->parse('una pizca de sal');

        $this->assertNull($parsed['quantity']);
        $this->assertNull($parsed['unit']);
        $this->assertSame('una pizca de sal', $parsed['quantity_text']);
        $this->assertSame('', $parsed['name']);
    }

    public function test_an_empty_line_is_not_an_ingredient(): void
    {
        $parsed = $this->parse('   ');

        $this->assertSame('', $parsed['original_text']);
        $this->assertNull($parsed['quantity']);
        $this->assertSame('', $parsed['name']);
    }

    public function test_units_are_matched_case_insensitively(): void
    {
        $this->assertSame('G', $this->parse('300 G de harina')['unit']);
        $this->assertSame('Harina', $this->parse('300 G de Harina')['name']);
    }
}
