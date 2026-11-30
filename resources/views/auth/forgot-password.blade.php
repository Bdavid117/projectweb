<x-layouts.guest title="Recuperar contraseña · Trayectoria Estudiantil">
    <div class="mx-auto flex min-h-full w-full max-w-[480px] flex-col justify-center gap-8 px-6 py-10">
        <a href="{{ route('login.show') }}" class="flex w-fit items-center gap-3" aria-label="Trayectoria Estudiantil">
            <x-logo class="h-[44px] w-auto" />
            <span class="font-display text-xl font-bold text-[var(--trz-tinta)]">Trayectoria Estudiantil</span>
        </a>

        <form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-5" novalidate>
            @csrf
            <div class="flex flex-col gap-2">
                <h1 class="text-[28px] font-semibold leading-tight text-[var(--trz-tinta)] sm:text-[32px]">Recuperar contraseña</h1>
                <p class="text-base text-[var(--trz-texto-2)]">Escriba su correo institucional y le enviaremos un enlace para elegir una contraseña nueva. El enlace caduca a los 60 minutos y solo sirve una vez.</p>
            </div>

            @if(session('status'))
                <x-flash :message="session('status')" />
            @endif

            <x-form-field label="Correo institucional" name="email" type="email" placeholder="usuario@unal.edu.co" icon="mail" autocomplete="username" :value="old('email')" />

            <x-button variant="primary" type="submit" class="mt-1 w-full min-h-12" data-busy-label="Enviando…">Enviar enlace</x-button>

            <x-back-link :href="route('login.show')">Volver a iniciar sesión</x-back-link>
        </form>
    </div>
</x-layouts.guest>
