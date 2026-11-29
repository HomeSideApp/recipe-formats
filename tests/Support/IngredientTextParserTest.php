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
        // El `preg_split` usa la palabra clave como separador y no la devuelve:
        // la preparación queda sin el verbo ("finamente", no "picados finamente").
        // Es lo que hace hoy; se fija tal cual para poder mover la clase.
        $this->assertSame('cebollas', $parsed['name']);
        $this->assertSame('finamente', $parsed['preparation']);
    }

    /**
     * La lista de preparaciones del split está en masculino (`picados?`,
     * `cortados?`), así que "picadas" no corta nada y la preparación se queda
     * dentro del nombre. Se fija el comportamiento actual: mover la clase no
     * puede cambiar resultados, y el arreglo del género es una unidad aparte.
     */
    public function test_a_feminine_preparation_stays_inside_the_name_today(): void
    {
        $parsed = $this->parse('2 unidades de cebollas, picadas finamente');

        $this->assertSame('cebollas, picadas finamente', $parsed['name']);
        $this->assertNull($parsed['preparation']);
    }

    /**
     * La clase se documenta con "2 cebollas grandes, finamente picadas →
     * quantity: 2, unit: null", pero el código sólo reconoce la cantidad cuando
     * hay una unidad conocida: sin unidad, la línea entera queda como texto.
     * Se fija lo que hace, no lo que promete, porque mover la clase a un paquete
     * no puede cambiar resultados de importación. La diferencia queda anotada
     * como deuda aparte.
     */
    public function test_a_count_without_a_known_unit_stays_as_free_text(): void
    {
        $parsed = $this->parse('2 cebollas grandes, finamente picadas');

        $this->assertNull($parsed['quantity']);
        $this->assertNull($parsed['unit']);
        $this->assertSame('2 cebollas grandes, finamente picadas', $parsed['quantity_text']);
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
