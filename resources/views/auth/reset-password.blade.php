<x-layouts.guest title="Nueva contraseña · Trayectoria Estudiantil">
    <div class="mx-auto flex min-h-full w-full max-w-[520px] flex-col justify-center gap-8 px-6 py-10">
        <a href="{{ route('login.show') }}" class="flex w-fit items-center gap-3" aria-label="Trayectoria Estudiantil">
            <x-logo class="h-[44px] w-auto" />
            <span class="font-display text-xl font-bold text-[var(--trz-tinta)]">Trayectoria Estudiantil</span>
        </a>

        <form method="POST" action="{{ route('password.update') }}" class="flex flex-col gap-5" novalidate>
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div class="flex flex-col gap-2">
                <h1 class="text-[28px] font-semibold leading-tight text-[var(--trz-tinta)] sm:text-[32px]">Crear una contraseña nueva</h1>
                <p class="text-base text-[var(--trz-texto-2)]">Mínimo 8 caracteres, con letras y números. Al guardarla, el enlace deja de funcionar.</p>
            </div>

            <x-form-field label="Correo institucional" name="email" type="email" icon="mail" autocomplete="username" :value="old('email', $email)" />
            <x-form-field label="Nueva contraseña" name="password" type="password" autocomplete="new-password" />
            <x-form-field label="Confirmar contraseña" name="password_confirmation" type="password" autocomplete="new-password" />

            <x-button variant="primary" type="submit" class="mt-1 w-full min-h-12">Guardar contraseña</x-button>
            <x-link-arrow :href="route('password.request')" icon="arrow-left">Pedir un enlace nuevo</x-link-arrow>
        </form>
    </div>
</x-layouts.guest>
