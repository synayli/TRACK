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
                wire:model="password"
                :label="__('New password')"
                type="password"
                required
                autocomplete="new-password"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <div class="rounded-lg border border-[#E5ECE8] bg-[#F8FAF9] p-2.5 dark:border-zinc-700 dark:bg-zinc-800">
                <p class="mb-2 text-xs font-semibold text-[#286B57] dark:text-green-400">
                    Password Requirements
                </p>
                <div class="grid grid-cols-2 gap-x-2 gap-y-1">
                    <p class="text-xs text-gray-600 dark:text-gray-400">• 8 characters minimum</p>
                    <p class="text-xs text-gray-600 dark:text-gray-400">• Uppercase letter (A–Z)</p>
                    <p class="text-xs text-gray-600 dark:text-gray-400">• Lowercase letter (a–z)</p>
                    <p class="text-xs text-gray-600 dark:text-gray-400">• Number (0–9)</p>
                    <p class="col-span-2 text-xs text-gray-600 dark:text-gray-400">• Special character (!@#$%^&*)</p>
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
