<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Igual que el del framework, pero al devolver el formulario solo conserva los valores escalares. Un valor enviado como
     * arreglo (`descripcion[]=x`) que fallaba la validación se guardaba como «old» y rompía la pantalla siguiente con un 500.
     */
    protected function invalid($request, ValidationException $exception)
    {
        $input = array_filter($request->input(), fn ($value) => ! is_array($value));

        return redirect($exception->redirectTo ?? url()->previous())
            ->withInput(Arr::except($input, $this->dontFlash))
            ->withErrors($exception->errors(), $request->input('_error_bag', $exception->errorBag));
    }

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });
    }
}
