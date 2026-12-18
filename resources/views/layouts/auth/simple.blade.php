<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="relative flex min-h-screen flex-col overflow-x-hidden bg-slate-50 text-slate-900 antialiased selection:bg-teal-500/30 selection:text-teal-900 dark:bg-[#090D12] dark:text-slate-100 dark:selection:bg-teal-400/30 dark:selection:text-teal-200">
        
        <!-- Subtle Cyber Grid & Ambient Glow Background (Light & Dark Adaptive) -->
        <div class="pointer-events-none fixed inset-0 -z-10 overflow-hidden">
            <!-- Technical Grid Pattern -->
            <div class="absolute inset-0 bg-[linear-gradient(to_right,#0f172a0a_1px,transparent_1px),linear-gradient(to_bottom,#0f172a0a_1px,transparent_1px)] bg-[size:32px_32px] dark:bg-[linear-gradient(to_right,#2dd4bf0a_1px,transparent_1px),linear-gradient(to_bottom,#2dd4bf0a_1px,transparent_1px)]"></div>
            
            <!-- Radial Ambient Glows -->
            <div class="absolute -top-32 left-1/2 h-[420px] w-[720px] -translate-x-1/2 rounded-full bg-teal-500/10 blur-[120px] dark:bg-teal-500/15"></div>
            <div class="absolute -bottom-32 right-1/4 h-[320px] w-[520px] rounded-full bg-amber-500/10 blur-[120px] dark:bg-amber-400/10"></div>
        </div>

        <!-- Main Centered Viewport -->
        <div class="flex flex-1 flex-col items-center justify-center p-4 sm:p-6 md:p-10">
            <div class="w-full max-w-md">
                
                <!-- Elevated Cyber/Governance Auth Card -->
                <div class="relative overflow-hidden rounded-2xl border border-slate-200/90 bg-white/85 p-6 shadow-xl shadow-slate-900/5 backdrop-blur-xl sm:p-8 dark:border-teal-500/20 dark:bg-[#101820]/90 dark:shadow-2xl dark:shadow-black/60">
                    
                    <!-- Top Teal-to-Gold Accent Bar -->
                    <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-teal-500 via-emerald-400 to-amber-400"></div>

                    <!-- Corner HUD Brackets -->
                    <span class="pointer-events-none absolute top-3 left-3 h-2.5 w-2.5 border-t-2 border-l-2 border-teal-600/40 dark:border-teal-400/50"></span>
                    <span class="pointer-events-none absolute top-3 right-3 h-2.5 w-2.5 border-t-2 border-r-2 border-amber-500/40 dark:border-amber-400/50"></span>
                    <span class="pointer-events-none absolute bottom-3 left-3 h-2.5 w-2.5 border-b-2 border-l-2 border-amber-500/40 dark:border-amber-400/50"></span>
                    <span class="pointer-events-none absolute bottom-3 right-3 h-2.5 w-2.5 border-b-2 border-r-2 border-teal-600/40 dark:border-teal-400/50"></span>

                    <!-- Brand Header -->
                    <div class="flex flex-col items-center text-center">
                        <a href="{{ route('home') }}" class="group inline-flex flex-col items-center -mb-3 focus:outline-none" wire:navigate>
                            <img
                                src="{{ asset('logo_track.png') }}"
                                alt="TRACK - Task, Risk, Audit & Compliance Keeper"
                                class="w-72 sm:w-80 h-auto object-contain transition-transform duration-300 group-hover:scale-[1.02] drop-shadow-[0_2px_10px_rgba(15,23,42,0.12)] dark:drop-shadow-[0_0_18px_rgba(45,212,191,0.18)]"
                            />
                            <span class="sr-only">{{ config('app.name', 'TRACK') }}</span>
                        </a>
                    </div>

                    <!-- Form Slot (Email, Password, Remember Me, Submit) -->
                    <div class="flex flex-col gap-5">
                        {{ $slot }}
                    </div>

                    <!-- Bottom Pillar Footer -->
                    <div class="mt-6 border-t border-slate-200/80 pt-4 text-center dark:border-slate-800">
                        <p class="text-[11px] font-medium tracking-widest text-slate-400 uppercase dark:text-slate-500">
                            Task &bull; Risk &bull; Audit &bull; Compliance
                        </p>
                    </div>
                </div>

            </div>
        </div>

        {{-- DIASPORA Footer --}}
        <footer class="mt-auto w-full border-t border-slate-200/80 px-4 py-4 dark:border-slate-800">
            <div class="flex flex-col items-center justify-center gap-1.5 text-center">

                <span class="text-xs text-slate-500 dark:text-slate-400">
                    Designed and Developed by
                </span>

                <img
                    src="{{ asset('LOGO-DSB-light-mode.png') }}"
                    alt="DIASPORA Sdn. Bhd."
                    class="h-7 w-auto object-contain dark:hidden"
                />

                <img
                    src="{{ asset('LOGO-DSB-dark-mode.png') }}"
                    alt="DIASPORA Sdn. Bhd."
                    class="hidden h-7 w-auto object-contain dark:block"
                />

                <p class="text-xs text-slate-500 dark:text-slate-400">
                    © {{ date('Y') }} Diaspora Sdn. Bhd. All rights reserved.
                </p>

            </div>
        </footer>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>