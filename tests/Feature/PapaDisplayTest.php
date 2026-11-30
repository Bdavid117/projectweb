<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicRecord;
use App\Models\Student;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** El PAPA de un estudiante se muestra con las dos cifras que entrega la institución: 4,95 nunca puede verse «5,0». */
class PapaDisplayTest extends TestCase
{
    use RefreshDatabase;

    /** El registro del periodo vigente (2026-2): el que muestran la ficha y el listado. */
    private function currentRecord(Student $student): AcademicRecord
    {
        return AcademicRecord::where('student_id', $student->id)->whereHas('term', fn ($q) => $q->where('codigo', '2026-2'))->firstOrFail();
    }

    public function test_a_papa_of_4_95_is_shown_in_full_on_the_ficha_the_listing_and_the_student_history(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = $this->signInSeeded(Role::Estudiante);
        $record = $this->currentRecord($user->student);
        $record->update(['papa' => 4.95, 'promedio_periodo' => 4.99]);
        $student = $user->student;

        $this->get('/historia-academica')->assertOk()->assertSee('4,95')->assertSee('4,99');

        $this->signInSeeded(Role::Coordinacion);
        $this->main("/estudiantes/{$student->id}")->assertSee('4,95')->assertSee('4,99');
        $this->main('/estudiantes')->assertSee('4,95');
    }

    public function test_a_papa_just_under_the_alert_threshold_does_not_look_like_the_threshold(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = Student::where('codigo', '2020123')->firstOrFail();
        $this->currentRecord($student)->update(['papa' => 2.96]);

        $this->signInSeeded(Role::Coordinacion);

        $this->main("/estudiantes/{$student->id}")->assertSee('2,96');
    }
}
