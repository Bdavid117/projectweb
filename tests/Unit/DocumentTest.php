<?php

namespace Tests\Unit;

use App\Support\Document;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** La forma canónica del documento con la que se cruzan las cargas de Excel, la API institucional y la creación manual. */
class DocumentTest extends TestCase
{
    public static function sameDocument(): iterable
    {
        yield 'tal cual' => ['1088000001'];
        yield 'número entero' => [1088000001];
        yield 'número decimal de Excel' => [1088000001.0];
        yield 'texto con .0 de una hoja o un CSV' => ['1088000001.0'];
        yield 'texto con ,00' => ['1088000001,00'];
        yield 'puntos de miles' => ['1.088.000.001'];
        yield 'espacios' => [' 1 088 000 001 '];
        yield 'espacio de no separación al copiar de la web' => ["1088000001\u{00A0}"];
        yield 'guion' => ['1088000-001'];
        yield 'apóstrofo con que Excel fuerza texto' => ["'1088000001"];
        yield 'cero a la izquierda' => ['01088000001'];
        yield 'prefijo CC' => ['CC 1088000001'];
        yield 'prefijo cc con punto' => ['c.c. 1.088.000.001'];
        yield 'prefijo TI' => ['TI-1088000001'];
    }

    #[DataProvider('sameDocument')]
    public function test_every_usual_way_of_writing_a_document_gives_the_same_key(mixed $written): void
    {
        $this->assertSame('1088000001', Document::normalize($written));
    }

    public function test_letters_are_kept_in_capitals_and_are_not_mistaken_for_a_prefix(): void
    {
        $this->assertSame('AB123456', Document::normalize(' ab 12.345-6 '));
        $this->assertSame('PA0012345', Document::normalize('pa0012345'), 'Un pasaporte conserva sus ceros: no es solo números.');
        $this->assertSame('CCX123', Document::normalize('CCX123'));
    }

    public function test_thousand_groups_ending_in_zeros_are_not_taken_for_a_decimal(): void
    {
        $this->assertSame('1088000', Document::normalize('1.088.000'));
        $this->assertSame('1088000', Document::normalize('1088.000'));
    }

    public function test_empty_values_give_an_empty_key(): void
    {
        foreach ([null, '', '   ', "\u{00A0}", '.-', false, []] as $empty) {
            $this->assertSame('', Document::normalize($empty));
        }
        $this->assertSame('0', Document::normalize('000'));
    }
}
