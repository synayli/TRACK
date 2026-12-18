<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>

    <body class="min-h-screen bg-[#F4F7F5] text-[#263B33] dark:bg-zinc-950 dark:text-zinc-100">

        {{-- Desktop Sidebar --}}
        <flux:sidebar
            sticky
            collapsible="mobile"
            class="border-e border-[#E5ECE8] bg-white dark:border-zinc-800 dark:bg-zinc-900"
        >
            {{-- Logo --}}
            <flux:sidebar.header class="px-5 py-5">
                <x-app-logo
                    :sidebar="true"
                    href="{{ route('dashboard') }}"
                    wire:navigate
                />

                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            {{-- Main Navigation --}}
            <flux:sidebar.nav class="px-3 [&_[data-flux-sidebar-item]]:transition-colors">

                <flux:sidebar.group
                    :heading="__('WORKSPACE')"
                    class="grid"
                >
                    <flux:sidebar.item
                        icon="home"
                        :href="route('dashboard')"
                        :current="request()->routeIs('dashboard')"
                        wire:navigate
                    >
                        Dashboard
                    </flux:sidebar.item>

                    <flux:sidebar.item
                        icon="shield-check"
                        :href="route('risk-treatments.index')"
                        :current="request()->routeIs('risk-treatments.*')"
                        wire:navigate
                    >
                        Risk Treatment Plan
                    </flux:sidebar.item>

                    <flux:sidebar.item
                        icon="clipboard-document-check"
                        :href="route('audit-findings.index')"
                        :current="request()->routeIs('audit-findings.*')"
                        wire:navigate
                    >
                        Audit Findings
                    </flux:sidebar.item>

                    <flux:sidebar.item
                        icon="calendar"
                        :href="route('project-activities.index')"
                        :current="request()->routeIs('project-activities.*')"
                        wire:navigate
                    >
                        Project Activity
                    </flux:sidebar.item>

                </flux:sidebar.group>
                    
                @if (auth()->user()->isSuperAdmin() || auth()->user()->isAdmin())
                    <flux:sidebar.group
                        :heading="__('ADMINISTRATION')"
                        class="grid"
                    >
                        <flux:sidebar.item
                            icon="users"
                            :href="route('staff.index')"
                            :current="request()->routeIs('staff.*')"
                            wire:navigate
                        >
                            Staff Management
                        </flux:sidebar.item>

                        @if (auth()->user()->isSuperAdmin())
                            <flux:sidebar.item
                                icon="building-office"
                                :href="route('companies.index')"
                                :current="request()->routeIs('companies.*')"
                                wire:navigate
                            >
                                Companies
                            </flux:sidebar.item>
                        @endif
                    </flux:sidebar.group>
                @endif

            </flux:sidebar.nav>

                {{-- Implementation Context --}}
                <div class="px-3 py-3">
                    <livewire:implementation-year-selector />
                </div>
            <flux:spacer />

            {{-- Bottom Navigation --}}
            <flux:sidebar.nav class="px-3 [&_[data-flux-sidebar-item]]:transition-colors">

                <flux:sidebar.group
                    :heading="__('PREFERENCES')"
                    class="grid"
                >
                    <flux:sidebar.item
                        icon="cog"
                        :href="route('profile.edit')"
                        wire:navigate
                    >
                        Settings
                    </flux:sidebar.item>
                </flux:sidebar.group>

            </flux:sidebar.nav>

            {{-- User Profile --}}
            <div class="border-t border-[#E5ECE8] p-3 dark:border-zinc-800">
                <x-desktop-user-menu
                    class="hidden lg:block"
                    :name="auth()->user()->name"
                />
            </div>

        </flux:sidebar>

        {{-- Mobile Header --}}
        <flux:header class="border-b border-[#E5ECE8] bg-white dark:border-zinc-800 dark:bg-zinc-900 lg:hidden">

            <flux:sidebar.toggle
                class="lg:hidden"
                icon="bars-2"
                inset="left"
            />

            <flux:spacer />

            <flux:dropdown position="top" align="end">

                <flux:profile
                    :name="auth()->user()->name"
                    :initials="auth()->user()->initials()"
                    :avatar="auth()->user()->profile_photo_path ? asset('storage/' . auth()->user()->profile_photo_path) : null"
                    icon-trailing="chevron-down"
                />

                <flux:menu>

                    <flux:menu.radio.group>
                        <div class="p-2">
                            <div class="flex items-center gap-3">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                    :src="auth()->user()->profile_photo_path ? asset('storage/' . auth()->user()->profile_photo_path) : null"
                                />

                                <div class="min-w-0">
                                    <flux:heading class="truncate">
                                        {{ auth()->user()->name }}
                                    </flux:heading>

                                    <flux:text class="truncate">
                                        {{ auth()->user()->email }}
                                    </flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.item
                        :href="route('profile.edit')"
                        icon="cog"
                        wire:navigate
                    >
                        Settings
                    </flux:menu.item>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf

                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                        >
                            Log out
                        </flux:menu.item>
                    </form>

                </flux:menu>
            </flux:dropdown>

        </flux:header>

        {{-- Main Content --}}
        {{ $slot }}

        {{-- Toast Notifications --}}
        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @livewireScripts
        @fluxScripts

    </body>
</html>