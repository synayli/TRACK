<x-layouts::auth :title="__('Reset password')">
    <div class="flex flex-col gap-6">
        <x-auth-header
            :title="__('Reset password')"
            :description="__('Please enter your new password below')"
        />

        <!-- Session Status -->
        <x-auth-session-status class="text-center" :status="session('status')" />

        <form
            method="POST"
            action="{{ route('password.update') }}"
            class="flex flex-col gap-6"
            x-data="{
                password: '',
                confirmation: '',
                get checks() {
                    return {
                        length: this.password.length >= 12,
                        uppercase: /[A-Z]/.test(this.password),
                        lowercase: /[a-z]/.test(this.password),
                        number: /[0-9]/.test(this.password),
                        symbol: /[^A-Za-z0-9]/.test(this.password)
                    };
                },
                get matches() {
                    return this.confirmation !== '' && this.password === this.confirmation;
                }
            }"
        >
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
                x-model="password"
                :label="__('Password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <!-- Password Requirements -->
            <div class="rounded-lg border border-[#E5ECE8] bg-[#F8FAF9] p-3 dark:border-zinc-700 dark:bg-zinc-800">
                <p class="mb-2 text-xs font-semibold text-[#286B57] dark:text-green-400">
                    Password Requirements
                </p>

                <div class="grid grid-cols-2 gap-x-4 gap-y-2">
                    <template
                        x-for="item in [
                            { key: 'length', label: '12 characters minimum' },
                            { key: 'uppercase', label: 'Uppercase letter (A-Z)' },
                            { key: 'lowercase', label: 'Lowercase letter (a-z)' },
                            { key: 'number', label: 'Number (0-9)' },
                            { key: 'symbol', label: 'Special character (!@#$%^&*)' }
                        ]"
                        :key="item.key"
                    >
                        <p
                            class="text-xs"
                            :class="[
                                checks[item.key]
                                    ? 'text-green-600 dark:text-green-400'
                                    : 'text-gray-500 dark:text-gray-400',
                                item.key === 'symbol' ? 'col-span-2' : ''
                            ]"
                        >
                            <span x-text="checks[item.key] ? '✓' : '○'"></span>
                            <span x-text="item.label"></span>
                        </p>
                    </template>
                </div>
            </div>

            <!-- Confirm Password -->
            <flux:input
                name="password_confirmation"
                x-model="confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Confirm password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <!-- Password Match Detector -->
            <div x-show="confirmation !== ''" x-cloak>
                <p
                    x-show="matches"
                    class="text-xs font-medium text-green-600 dark:text-green-400"
                >
                    ✓ Passwords match
                </p>

                <p
                    x-show="!matches"
                    class="text-xs font-medium text-red-500"
                >
                    ✗ Passwords do not match
                </p>
            </div>

            <!-- Submit -->
            <div class="flex items-center justify-end">
                <flux:button
                    type="submit"
                    variant="primary"
                    class="w-full"
                    data-test="reset-password-button"
                >
                    {{ __('Reset password') }}
                </flux:button>
            </div>
        </form>
    </div>
</x-layouts::auth>
