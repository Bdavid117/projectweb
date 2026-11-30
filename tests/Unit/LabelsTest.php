<?php

namespace Tests\Unit;

use App\Models\AcademicTerm;
use App\Models\CommitteeRequest;
use App\Support\Labels;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class LabelsTest extends TestCase
{
    public function test_student_status_maps_to_text_and_tone(): void
    {
        $this->assertSame(['Activo', 'success'], Labels::studentStatus('activo'));
        $this->assertSame(['En riesgo', 'danger'], Labels::studentStatus('en_riesgo'));
        $this->assertSame(['Intercambio', 'info'], Labels::studentStatus('intercambio'));
        $this->assertSame(['Algo raro', 'info'], Labels::studentStatus('algo_raro'));
    }

    public function test_request_status_uses_the_decision_once_decided(): void
    {
        $this->assertSame(['Radicada', 'neutral'], Labels::requestStatus(new CommitteeRequest(['estado' => 'radicada'])));
        $this->assertSame(['En revisión', 'review'], Labels::requestStatus(new CommitteeRequest(['estado' => 'en_revision'])));
        $this->assertSame(['Aprobada', 'success'], Labels::requestStatus(new CommitteeRequest(['estado' => 'con_decision', 'decision' => 'aprobada'])));
        $this->assertSame(['Rechazada', 'danger'], Labels::requestStatus(new CommitteeRequest(['estado' => 'con_decision', 'decision' => 'rechazada'])));
        $this->assertSame(['Aplazada', 'warning'], Labels::requestStatus(new CommitteeRequest(['estado' => 'con_decision', 'decision' => 'aplazada'])));
    }

    public function test_decimals_use_a_comma_and_missing_values_a_dash(): void
    {
        $this->assertSame('4,1', Labels::decimal(4.07));
        $this->assertSame('3,0', Labels::decimal('3'));
        $this->assertSame('1.204,5', Labels::decimal(1204.5));
        $this->assertSame('—', Labels::decimal(null));
        $this->assertSame('2026-2', Labels::termLabel(new AcademicTerm(['codigo' => '2026-2'])));
    }

    public function test_period_date_and_bytes_formatting(): void
    {
        $this->assertSame('2026-1', Labels::period(Carbon::parse('2026-06-30')));
        $this->assertSame('2026-2', Labels::period(Carbon::parse('2026-07-01')));
        $this->assertSame('12/09/2026', Labels::date(Carbon::parse('2026-09-12')));
        $this->assertSame('—', Labels::date(null));
        $this->assertSame('340 KB', Labels::bytes(348160));
        $this->assertSame('1,2 MB', Labels::bytes(1258291));
        $this->assertSame('Radicada', Labels::stateLabel('radicada'));
        $this->assertSame('En revisión', Labels::stateLabel('en_revision'));
        $this->assertSame('Con decisión', Labels::stateLabel('con_decision'));
    }

    public function test_papa_keeps_the_two_decimals_the_institution_gives(): void
    {
        $this->assertSame('4,95', Labels::papa('4.95'), 'Con un decimal se veía «5,0»: un PAPA imposible.');
        $this->assertSame('2,96', Labels::papa(2.96), 'Con un decimal se veía «3,0» aunque está bajo el umbral de 3,00.');
        $this->assertSame('3,00', Labels::papa('3'));
        $this->assertSame('3,10', Labels::papa('3.1'));
        $this->assertSame('—', Labels::papa(null));
        $this->assertSame('3,7', Labels::decimal(3.7), 'Los promedios de una cohorte siguen con un decimal.');
    }

    public function test_decimal_input_uses_a_comma_and_drops_trailing_zeros(): void
    {
        $this->assertSame('78,4', Labels::decimalInput('78.40'));
        $this->assertSame('340,5', Labels::decimalInput(340.5));
        $this->assertSame('300', Labels::decimalInput('300.00'));
        $this->assertSame('0', Labels::decimalInput('0.00'));
        $this->assertSame('', Labels::decimalInput(null));
        $this->assertSame('', Labels::decimalInput(''));
    }
}
