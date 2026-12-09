<x-layouts::auth :title="__('Reset password')">
    <div class="flex flex-col gap-6">
        <x-auth-header :title="__('Reset password')" :description="__('Please enter your new password below')" />

        <!-- Session Status -->
        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('password.update') }}" class="flex flex-col gap-6">
            @csrf
            <!-- Token -->
            <input type="hidden" name="token" value="{{ request()->route('token') }}">

            <!-- Email Address -->
            <flux:input
                name="email"
                value="{{ request('email') }}"
                :label="__('Email')"
                type="email"
                required
                autocomplete="email"
            />

            <!-- Password -->
            <flux:input
                name="password"
                :label="__('Password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <div class="rounded-lg border border-[#E5ECE8] bg-[#F8FAF9] p-2.5 dark:border-zinc-700 dark:bg-zinc-800">
                <p class="mb-2 text-xs font-semibold text-[#286B57] dark:text-green-400">
                    Password Requirements
                </p>
                <div class="grid grid-cols-2 gap-x-2 gap-y-1">
                    <p class="text-xs text-gray-600 dark:text-gray-400">• 12 characters minimum</p>
                    <p class="text-xs text-gray-600 dark:text-gray-400">• Uppercase letter (A–Z)</p>
                    <p class="text-xs text-gray-600 dark:text-gray-400">• Lowercase letter (a–z)</p>
                    <p class="text-xs text-gray-600 dark:text-gray-400">• Number (0–9)</p>
                    <p class="col-span-2 text-xs text-gray-600 dark:text-gray-400">• Special character (!@#$%^&*)</p>
                </div>
            </div>

            <!-- Confirm Password -->
            <flux:input
                name="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Confirm password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <div class="flex items-center justify-end">
                <flux:button type="submit" variant="primary" class="w-full" data-test="reset-password-button">
                    {{ __('Reset password') }}
                </flux:button>
            </div>
        </form>
    </div>
</x-layouts::auth>
