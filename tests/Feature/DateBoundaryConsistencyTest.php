<?php

namespace Tests\Feature;

use App\Models\Internship;
use App\Models\Student;
use App\Models\TutorAssignment;
use App\Models\Tutorship;
use App\Support\StudentDashboard;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** En la frontera (el último día de una práctica, el día 90 sin tutoría) todas las pantallas deben decir lo mismo. */
class DateBoundaryConsistencyTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_an_internship_is_still_in_course_on_its_last_day_and_finished_the_day_after(): void
    {
        $this->seed(DatabaseSeeder::class);
        $internship = Internship::orderBy('id')->firstOrFail();
        $internship->forceFill(['fecha_inicio' => '2026-08-03', 'fecha_fin' => '2026-11-20'])->save();

        Carbon::setTestNow('2026-11-20 15:30:00');
        $this->assertFalse($internship->fresh()->isFinished(), 'El 20/11 todavía es su último día: la métrica del programa la cuenta en curso.');

        Carbon::setTestNow('2026-11-21 00:10:00');
        $this->assertTrue($internship->fresh()->isFinished());
    }

    public function test_a_tutoring_exactly_90_days_old_is_not_stale_but_91_is(): void
    {
        $this->seed(DatabaseSeeder::class);
        Carbon::setTestNow('2026-11-20 15:30:00');
        $tutor = $this->signInSeededTutor();
        $student = Student::whereIn('id', TutorAssignment::where('tutor_id', $tutor->id)->select('student_id'))
            ->whereDoesntHave('alerts', fn ($a) => $a->where('atendida', false))->orderBy('id')->firstOrFail();
        $name = $student->user->name;

        foreach (['2026-08-22' => false, '2026-08-21' => true] as $date => $stale) {
            Tutorship::where('student_id', $student->id)->update(['fecha' => $date]);

            $html = $this->main('/mis-asesorias')->getContent();
            $row = mb_substr($html, mb_strpos($html, $name) ?: 0, 1500);

            $this->assertSame($stale, str_contains($row, 'Sin tutoría reciente'), "Última tutoría el {$date}.");
        }
    }

    public function test_the_student_journey_and_the_dossier_agree_with_that_on_the_last_day(): void
    {
        $this->seed(DatabaseSeeder::class);
        $internship = Internship::orderBy('id')->firstOrFail();
        $internship->forceFill(['fecha_inicio' => '2026-08-03', 'fecha_fin' => '2026-11-20'])->save();
        Carbon::setTestNow('2026-11-20 15:30:00');

        $dashboard = StudentDashboard::for($internship->student);
        $step = collect($dashboard['journey']['steps'] ?? [])->firstWhere('key', 'practica');

        $this->assertSame('current', $step['state'] ?? null);
    }
}
