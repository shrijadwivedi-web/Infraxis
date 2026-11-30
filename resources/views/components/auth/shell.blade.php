@props([
    'title',
    'description' => null,
])

<section class="auth-shell application-settings-form">
    <div class="auth-shell-content">
        <div class="auth-card">
            <div class="auth-card-heading">
                <div class="mb-4 flex items-center gap-2.5">
                    <img src="/infraxis-logo.svg" alt="Infraxis" class="size-7" />
                    <div>
                        <div class="text-sm font-semibold tracking-tight text-black dark:text-fg">Infraxis</div>
                        <div class="text-[11px] text-neutral-500 dark:text-fg-faint">Infrastructure Orchestration &amp; Deployment Intelligence</div>
                    </div>
                </div>
                <h1>{{ $title }}</h1>
                @if ($description)
                    <p>{{ $description }}</p>
                @endif
            </div>

            <div class="auth-card-body">
                {{ $slot }}
            </div>

            @isset($footer)
                <footer class="auth-card-footer">
                    {{ $footer }}
                </footer>
            @endisset
        </div>
    </div>
</section>
