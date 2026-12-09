<?php

use App\Concerns\PasswordValidationRules;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Security settings')] class extends Component {
    use PasswordValidationRules;

    public string $current_password = '';
    public string $password = '';
    public string $password_confirmation = '';



    /**
     * Mount the component.
     */
    public function mount(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {

    }

    public function passwordRequirements(): array
    {
        return [
            'length' => mb_strlen($this->password) >= 12,
            'uppercase' => preg_match('/[A-Z]/', $this->password) === 1,
            'lowercase' => preg_match('/[a-z]/', $this->password) === 1,
            'number' => preg_match('/[0-9]/', $this->password) === 1,
            'symbol' => preg_match('/[^A-Za-z0-9]/', $this->password) === 1,
        ];
    }

    /** Update the password for the currently authenticated user. **/
    public function updatePassword(): void
    {
        $user = Auth::user();

        $rules = [
            'password' => $this->passwordRules(),
        ];

        // Existing users must verify their current password.
        // Newly created users changing their initial password do not.
        if (! $user->must_change_password) {
            $rules['current_password'] = $this->currentPasswordRules();
        }

        try {
            $validated = $this->validate($rules);
        } catch (ValidationException $e) {
            $this->reset('current_password', 'password', 'password_confirmation');

            throw $e;
        }

        $user->update([
            'password' => $validated['password'],
        ]);

        // Allow the user to access TRACK normally.
        $user->forceFill([
            'must_change_password' => false,
        ])->save();

        $this->reset('current_password', 'password', 'password_confirmation');

        Flux::toast(variant: 'success', text: __('Password updated.'));
    }


}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Security settings') }}</flux:heading>

    <x-pages::settings.layout :heading="__('Update password')" :subheading="__('Ensure your account is using a long, random password to stay secure')">
        <form method="POST" wire:submit="updatePassword" class="mt-6 space-y-6">
            @if (! auth()->user()->must_change_password)
                <flux:input
                    wire:model="current_password"
                    :label="__('Current password')"
                    type="password"
                    required
                    autocomplete="current-password"
                    viewable
                />
            @endif
            
            <flux:input
                wire:model.live="password"
                :label="__('New password')"
                type="password"
                required
                autocomplete="new-password"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            @php
                $requirements = $this->passwordRequirements();
                $metCount = count(array_filter($requirements));
                $progress = ($metCount / 5) * 100;
            @endphp

            <div class="rounded-lg border border-[#E5ECE8] bg-[#F8FAF9] p-3 dark:border-zinc-700 dark:bg-zinc-800">
                <div class="mb-2 flex items-center justify-between">
                    <p class="text-xs font-semibold text-[#286B57] dark:text-green-400">
                        Password Requirements
                    </p>
                    <span class="text-xs font-medium text-gray-500">
                        {{ $metCount }}/5 completed
                    </span>
                </div>

                <div class="mb-3 h-2 overflow-hidden rounded-full bg-gray-200 dark:bg-zinc-700">
                    <div class="h-full rounded-full bg-[#286B57] transition-all duration-300"
                        style="width: {{ $progress }}%">
                    </div>
                </div>

                <div class="space-y-2 text-xs">
                    @foreach ([
                        'length' => 'At least 12 characters',
                        'uppercase' => 'One uppercase letter (A-Z)',
                        'lowercase' => 'One lowercase letter (a-z)',
                        'number' => 'One number (0-9)',
                        'symbol' => 'One special character (!@#$%^&*)',
                    ] as $key => $label)
                        <div class="flex items-center gap-2">
                            @if ($requirements[$key])
                                <span class="font-bold text-green-600">✓</span>
                                <span class="text-green-700 dark:text-green-400">{{ $label }}</span>
                            @else
                                <span class="font-bold text-gray-400">○</span>
                                <span class="text-gray-500 dark:text-gray-400">{{ $label }}</span>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>

            <flux:input
                wire:model="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <div class="flex items-center gap-4">
                <flux:button variant="primary" type="submit" data-test="update-password-button">
                    {{ __('Save') }}
                </flux:button>
            </div>
        </form>

    </x-pages::settings.layout>

</section>
