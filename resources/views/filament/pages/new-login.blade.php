@php
    $isMultiFactorChallenge = filled($this->userUndertakingMultiFactorAuthentication);
@endphp

<section class="esh-login-page">
    <div class="esh-login-shell" aria-label="ESH Safety Audit login">
        <aside class="esh-login-visual" aria-label="Safety audit overview">
            <div class="esh-login-hero">
                <span class="esh-login-kicker">HRAD System</span>
                <p>
                    A secure workspace for HR, auditors, and site leaders to review observations,
                    assign ownership, and keep employee safety actions moving.
                </p>
            </div>

            <div class="esh-login-safety-card" aria-label="Audit readiness checklist">
                <div class="esh-login-safety-card-header">
                    <span class="esh-login-icon-chip" aria-hidden="true">
                        <svg viewBox="0 0 24 24" role="img">
                            <path d="M9 6.75h10" />
                            <path d="M9 12h10" />
                            <path d="M9 17.25h10" />
                            <path d="m4.75 6.75.85.85 1.65-1.85" />
                            <path d="m4.75 12 .85.85L7.25 11" />
                            <path d="m4.75 17.25.85.85 1.65-1.85" />
                        </svg>
                    </span>
                    <div>
                        <strong>Audit readiness</strong>
                        <span>Daily controls and HR compliance checkpoints</span>
                    </div>
                </div>

                <div class="esh-login-metrics">
                    <div>
                        <strong>24/7</strong>
                        <span>Safety access</span>
                    </div>
                    <div>
                        <strong>HRAD</strong>
                        <span>Review flow</span>
                    </div>
                    <div>
                        <strong>ESH</strong>
                        <span>Finding control</span>
                    </div>
                </div>
            </div>

            <div class="esh-login-accent-row" aria-hidden="true">
                <span></span>
                <span></span>
                <span></span>
            </div>
        </aside>

        <main @class([
            'esh-login-panel',
            'esh-login-panel-welcome' => $this->hasRememberedLoginProfile(),
        ]) aria-label="Sign in form">
            <div class="esh-login-logo" aria-label="ESH Audit">
                @if (\Illuminate\Support\Facades\Storage::disk('public')->exists('logo/esh-logo-black.png') && \Illuminate\Support\Facades\Storage::disk('public')->exists('logo/esh-logo-white.png'))
                <img
                    class="esh-login-logo-light"
                    src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url('logo/esh-logo-black.png') }}"
                    alt="ESH Audit logo"
                />
                <img
                    class="esh-login-logo-dark"
                    src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url('logo/esh-logo-white.png') }}"
                    alt="ESH Audit logo"
                />
                @else
                    <h1 class="text-2xl font-extrabold tracking-tight text-gray-950 dark:text-white">ESH AUDIT</h1>
                @endif
            </div>

            @if ($this->hasRememberedLoginProfile())
                <div class="esh-login-welcome-card" aria-label="Remembered login profile">
                    <img
                        src="{{ $this->rememberedLoginProfile['avatar_url'] ?? asset('favicon.svg') }}"
                        alt=""
                        class="esh-login-welcome-avatar"
                    />

                    <div class="esh-login-welcome-copy">
                        <span>Welcome back</span>
                        <strong>{{ $this->rememberedLoginProfile['name'] }}</strong>

                        @if (filled($this->rememberedLoginProfile['last_login_at']))
                            <p>
                                Last signed in
                                {{ \Illuminate\Support\Carbon::parse($this->rememberedLoginProfile['last_login_at'])->diffForHumans() }}
                            </p>
                        @endif
                    </div>

                    <button type="button" wire:click="useAnotherProfile" class="esh-login-profile-switch">
                        Use another profile
                    </button>
                </div>
            @endif

            <div class="esh-login-form-card">
                {{ $this->content }}

                <div class="mt-6 flex flex-col gap-3">
                    <div class="flex items-center gap-3 text-[0.7rem] font-semibold uppercase tracking-[0.2em] text-gray-400">
                        <span class="h-px flex-1 bg-gray-200 dark:bg-white/10"></span>
                        <span>{{ __('or') }}</span>
                        <span class="h-px flex-1 bg-gray-200 dark:bg-white/10"></span>
                    </div>

                    <a
                        href="{{ route('sso.login') }}"
                        class="flex w-full items-center justify-center gap-2 rounded-xl border border-gray-300 bg-white px-4 py-3 text-sm font-semibold text-gray-800 shadow-sm transition hover:bg-gray-50 dark:border-white/15 dark:bg-white/5 dark:text-white dark:hover:bg-white/10"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path d="M12 3 4.5 6v5.25c0 4.5 3.2 8.3 7.5 9.75 4.3-1.45 7.5-5.25 7.5-9.75V6L12 3Z" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="m8.75 12 2.25 2.25 4.25-4.5" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                        {{ __('Sign in with Oben Auth') }}
                        <x-filament::badge color="warning" size="sm">
                            {{ __('Beta') }}
                        </x-filament::badge>
                    </a>
                </div>
            </div>

            <div class="esh-login-panel-footer">
                <span>Protected employee safety workspace</span>
                <span>Audit trail enabled</span>
            </div>
        </main>
    </div>
</section>
