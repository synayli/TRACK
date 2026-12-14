<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main class="flex min-h-screen flex-col !pb-0">
        <div class="flex-1">
            {{ $slot }}
        </div>

        {{-- Powered by DIASPORA --}}
        <footer class="mt-auto border-t border-[#E5ECE8] pt-4 pb-3 dark:border-zinc-800">
            <div class="flex items-center justify-center gap-2">
                <span class="text-xs text-gray-500 dark:text-gray-400">
                    Powered by
                </span>

                <img
                    src="{{ asset('LOGO-DSB-light-mode.png') }}"
                    alt="DIASPORA Sdn Bhd"
                    class="h-6 w-auto object-contain dark:hidden"
                />

                <img
                    src="{{ asset('LOGO-DSB-dark-mode.png') }}"
                    alt="DIASPORA Sdn Bhd"
                    class="hidden h-6 w-auto object-contain dark:block"
                />
            </div>
        </footer>
    </flux:main>
</x-layouts::app.sidebar>