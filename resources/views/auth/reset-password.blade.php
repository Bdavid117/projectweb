<x-layouts.guest title="Nueva contraseña · Trayectoria Estudiantil">
    <div class="mx-auto flex min-h-full w-full max-w-[480px] flex-col justify-center gap-8 px-6 py-10">
        <a href="{{ route('login.show') }}" class="flex w-fit items-center gap-3" aria-label="Trayectoria Estudiantil">
            <x-logo class="h-[44px] w-auto" />
            <span class="font-display text-xl font-bold text-[var(--trz-tinta)]">Trayectoria Estudiantil</span>
        </a>

        <form method="POST" action="{{ route('password.update') }}" class="flex flex-col gap-5" novalidate>
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            <div class="flex flex-col gap-2">
                <h1 class="text-[28px] font-semibold leading-tight text-[var(--trz-tinta)] sm:text-[32px]">Nueva contraseña</h1>
                <p class="text-base text-[var(--trz-texto-2)]">Elija una contraseña de al menos 8 caracteres. Este enlace solo puede usarse una vez.</p>
            </div>

            <x-form-field label="Correo institucional" name="email" type="email" icon="mail" autocomplete="username" :value="old('email', $email)" />
            <x-form-field label="Nueva contraseña" name="password" type="password" autocomplete="new-password" />
            <x-form-field label="Confirme la nueva contraseña" name="password_confirmation" type="password" autocomplete="new-password" />

            <x-button variant="primary" type="submit" class="mt-1 w-full min-h-12" data-busy-label="Guardando…">Restablecer contraseña</x-button>

            <p class="text-[15px] text-[var(--trz-texto-2)]">¿El enlace ya no sirve? <a href="{{ route('password.request') }}" class="font-semibold text-[var(--trz-hilo-texto)] hover:underline">Solicite uno nuevo</a>.</p>
        </form>
    </div>
</x-layouts.guest>
