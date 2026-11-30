<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Crea una cuenta de Coordinación desde la consola. En producción no se siembra la demostración (sus cuentas tienen contraseña
 * conocida), así que este es el camino para la PRIMERA cuenta; las demás se crean desde «Usuarios y roles».
 */
class CrearCoordinacion extends Command
{
    protected $signature = 'coordinacion:crear
        {correo : Correo institucional con el que entrará}
        {--nombre= : Nombre completo (se pregunta si falta)}
        {--password= : Contraseña. Evítela si puede: queda en el historial del terminal; sin ella se pide sin mostrarla}
        {--generar : Genera una contraseña aleatoria y la muestra una sola vez}';

    protected $description = 'Crea una cuenta de Coordinación (la primera de una instalación nueva)';

    private const MIN_PASSWORD = 8;

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('correo')));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Escriba un correo válido, por ejemplo nombre@unal.edu.co.');

            return self::FAILURE;
        }

        if (User::where('email', $email)->exists()) {
            $this->error("Ya existe una cuenta con el correo {$email}.");

            return self::FAILURE;
        }

        $name = trim((string) ($this->option('nombre') ?? ($this->input->isInteractive() ? $this->ask('Nombre completo') : '')));

        if ($name === '') {
            $this->error('Falta el nombre completo (--nombre).');

            return self::FAILURE;
        }

        $generated = null;
        $password = $this->password($generated);

        if ($password === null) {
            return self::FAILURE;
        }

        $user = User::create(['name' => $name, 'email' => $email, 'role' => Role::Coordinacion, 'password' => $password, 'active' => true]);

        // La crea el sistema desde la consola: autor vacío («Sistema») y nunca la contraseña.
        AuditLog::create([
            'user_id' => null,
            'auditable_type' => $user->getMorphClass(),
            'auditable_id' => $user->id,
            'accion' => 'usuario_creado',
            'valores_anteriores' => [],
            'valores_nuevos' => ['name' => $user->name, 'email' => $user->email, 'role' => Role::Coordinacion->value, 'active' => true],
        ]);

        $this->info("Cuenta de Coordinación creada para {$email}.");

        if ($generated !== null) {
            $this->warn("Contraseña generada (se muestra una sola vez; cámbiela al entrar): {$generated}");
        }

        return self::SUCCESS;
    }

    /** La contraseña de la opción, una generada o la que se escribe (dos veces, sin mostrarla). Devuelve null si algo falla. */
    private function password(?string &$generated): ?string
    {
        if ($this->option('generar')) {
            return $generated = Str::password(16, symbols: false);
        }

        $password = $this->option('password');

        if ($password === null) {
            if (! $this->input->isInteractive()) {
                $this->error('Sin terminal interactivo, indique la contraseña con --password o --generar.');

                return null;
            }

            $password = (string) $this->secret('Contraseña (mínimo '.self::MIN_PASSWORD.' caracteres)');

            if ($password !== (string) $this->secret('Confirme la contraseña')) {
                $this->error('Las contraseñas no coinciden.');

                return null;
            }
        }

        if (mb_strlen((string) $password) < self::MIN_PASSWORD) {
            $this->error('La contraseña debe tener al menos '.self::MIN_PASSWORD.' caracteres.');

            return null;
        }

        return (string) $password;
    }
}
