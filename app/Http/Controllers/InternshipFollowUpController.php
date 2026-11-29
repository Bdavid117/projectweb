<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreInternshipFollowUpRequest;
use App\Models\Internship;
use App\Models\InternshipFollowUp;
use App\Support\Audit;
use App\Support\Navigation;
use App\Support\StudentProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** RF-23: seguimientos periódicos del asesor. Se acumulan; el autor puede corregirlos o borrarlos durante la ventana de edición. */
class InternshipFollowUpController extends Controller
{
    private const FIELDS = ['fecha', 'observacion'];

    public function store(StoreInternshipFollowUpRequest $request, Internship $practica): RedirectResponse
    {
        $followUp = $practica->followUps()->create($request->validated() + ['autor_id' => $request->user()->id]);

        Audit::log($request, $followUp, 'seguimiento_practica_registrado', [], $followUp->only(self::FIELDS));

        return redirect()->route('internships.manage', $practica)->with('status', 'Seguimiento registrado correctamente.');
    }

    public function edit(Request $request, InternshipFollowUp $seguimiento): View
    {
        $this->authorize('update', $seguimiento);

        $user = $request->user();

        return view('internships.follow-up-edit', [
            'user' => $user->viewData(),
            'navGroups' => Navigation::forRole($user->role, 'mis-practicas'),
            'student' => StudentProfile::header($seguimiento->internship->student),
            'followUp' => $seguimiento,
            'hours' => config('program.tutorship_edit_hours'),
        ]);
    }

    public function update(StoreInternshipFollowUpRequest $request, InternshipFollowUp $seguimiento): RedirectResponse
    {
        Audit::update($request, $seguimiento, $request->validated(), 'seguimiento_practica_actualizado');

        return redirect()->route('internships.manage', $seguimiento->internship_id)->with('status', 'Seguimiento actualizado correctamente.');
    }

    public function destroy(Request $request, InternshipFollowUp $seguimiento): RedirectResponse
    {
        $this->authorize('delete', $seguimiento);

        Audit::log($request, $seguimiento, 'seguimiento_practica_eliminado', $seguimiento->only(self::FIELDS));
        $seguimiento->delete();

        return redirect()->route('internships.manage', $seguimiento->internship_id)->with('status', 'Seguimiento eliminado.');
    }
}
