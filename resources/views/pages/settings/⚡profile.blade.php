
<?php

use App\Concerns\ProfileValidationRules;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Laravel\Facades\Image;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Profile settings')] class extends Component {
    use ProfileValidationRules;
    use WithFileUploads;

    public string $name = '';
    public string $email = '';
    public $photo = null;

    public function mount(): void
    {
        $this->name = Auth::user()->name;
        $this->email = Auth::user()->email;
    }

    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $validated = $this->validate($this->profileRules($user->id));

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        Flux::toast(variant: 'success', text: __('Profile updated.'));
    }

    public function uploadPhoto(): void
    {
        $this->validate([
            'photo' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png',
                'max:2048',
                'dimensions:max_width=1024,max_height=1024',
            ],
        ]);

        $user = Auth::user();

        // Process the uploaded image into a square 512 × 512 JPEG.
        $image = Image::decode($this->photo->getRealPath())
            ->cover(512, 512);

        $encodedImage = $image->encodeUsingFileExtension('jpg', quality: 85);

        // Generate a unique filename.
        $filename = Str::uuid() . '.jpg';
        $path = 'profile-photos/' . $filename;

        // Save the processed image to the public storage disk.
        $encodedImage->save(Storage::disk('public')->path($path));

        // Delete the previous photo only after the new one is saved.
        if ($user->profile_photo_path) {
            Storage::disk('public')->delete($user->profile_photo_path);
        }

        $user->profile_photo_path = $path;
        $user->save();

        $this->reset('photo');

        Flux::toast(variant: 'success', text: 'Profile picture updated.');
    }

    public function removePhoto(): void
    {
        $user = Auth::user();

        if ($user->profile_photo_path) {
            Storage::disk('public')->delete($user->profile_photo_path);

            $user->profile_photo_path = null;
            $user->save();
        }

        $this->reset('photo');

        Flux::toast(variant: 'success', text: 'Profile picture removed.');
    }

    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        $user->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }

    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        return Auth::user() instanceof MustVerifyEmail && ! Auth::user()->hasVerifiedEmail();
    }

    #[Computed]
    public function showDeleteUser(): bool
    {
        return ! Auth::user() instanceof MustVerifyEmail
            || (Auth::user() instanceof MustVerifyEmail && Auth::user()->hasVerifiedEmail());
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Profile settings') }}</flux:heading>

    <x-pages::settings.layout :heading="__('Profile')" :subheading="__('Update your name and email address')">

        
        {{-- PROFILE PICTURE --}}
        <div class="my-6 rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-[#1B2A21]">
            <div class="mb-5">
                <h3 class="text-base font-semibold text-gray-900 dark:text-white">
                    Profile Picture
                </h3>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Manage your account profile picture.
                </p>
            </div>

            <div class="flex flex-col gap-5 sm:flex-row sm:items-center">
                {{-- IMAGE PREVIEW --}}
                <div class="flex shrink-0 justify-center sm:justify-start">
                    @if ($photo)
                        <img
                            src="{{ $photo->temporaryUrl() }}"
                            alt="Profile picture preview"
                            class="h-24 w-24 rounded-full border-4 border-white object-cover shadow-md ring-1 ring-gray-200 dark:border-[#1B2A21] dark:ring-gray-600"
                        >
                    @elseif (Auth::user()->profile_photo_path)
                        <img
                            src="{{ route('profile-photo.show', ['v' => Auth::user()->profile_photo_path]) }}"
                            alt="Profile picture"
                            class="h-24 w-24 rounded-full border-4 border-white object-cover shadow-md ring-1 ring-gray-200 dark:border-[#1B2A21] dark:ring-gray-600"
                        >
                    @else
                        <div class="flex h-24 w-24 items-center justify-center rounded-full bg-[#286B57] text-2xl font-semibold text-white shadow-sm">
                            {{ Auth::user()->initials() }}
                        </div>
                    @endif
                </div>

                {{-- UPLOAD CONTROLS --}}
                <div class="min-w-0 flex-1 space-y-3 text-center sm:text-left">
                    <div>
                        <p class="text-sm font-semibold text-gray-800 dark:text-gray-100">
                            {{ Auth::user()->name }}
                        </p>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            JPG, JPEG or PNG · Maximum 2 MB · Up to 1024 × 1024 pixels
                        </p>
                    </div>

                    <div>
                        <input
                            id="profile-photo"
                            type="file"
                            wire:model="photo"
                            accept=".jpg,.jpeg,.png,image/jpeg,image/png"
                            class="block w-full text-sm text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-[#286B57] file:px-4 file:py-2 file:font-medium file:text-white file:transition hover:file:bg-[#205442] dark:text-gray-300"
                        >

                        @error('photo')
                            <p class="mt-2 text-sm text-red-600 dark:text-red-400">
                                {{ $message }}
                            </p>
                        @enderror

                        <p wire:loading wire:target="photo" class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                            Preparing image preview...
                        </p>
                    </div>

                    @if ($photo)
                        <div class="flex flex-wrap items-center justify-center gap-2 sm:justify-start">
                            <button
                                type="button"
                                wire:click="uploadPhoto"
                                wire:loading.attr="disabled"
                                wire:target="uploadPhoto"
                                class="inline-flex items-center rounded-lg bg-[#286B57] px-4 py-2 text-sm font-medium text-white transition hover:bg-[#205442] disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <span wire:loading.remove wire:target="uploadPhoto">Save Picture</span>
                                <span wire:loading wire:target="uploadPhoto">Saving...</span>
                            </button>

                            <button
                                type="button"
                                wire:click="$set('photo', null)"
                                class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-800"
                            >
                                Cancel
                            </button>
                        </div>
                    @elseif (Auth::user()->profile_photo_path)
                        <button
                            type="button"
                            wire:click="removePhoto"
                            wire:confirm="Are you sure you want to remove your profile picture?"
                            wire:loading.attr="disabled"
                            wire:target="removePhoto"
                            class="text-sm font-medium text-red-600 transition hover:text-red-700 hover:underline dark:text-red-400"
                        >
                            Remove picture
                        </button>
                    @endif
                </div>
            </div>
        </div>
        {{-- END PROFILE PICTURE --}}

        <form wire:submit="updateProfileInformation" class="my-6 w-full space-y-6">
            <flux:input wire:model="name" :label="__('Name')" type="text" required autofocus autocomplete="name" />

            <div>
                <flux:input wire:model="email" :label="__('Email')" type="email" required autocomplete="email" />

                @if ($this->hasUnverifiedEmail)
                    <div>
                        <flux:text class="mt-4">
                            {{ __('Your email address is unverified.') }}

                            <flux:link class="text-sm cursor-pointer" wire:click.prevent="resendVerificationNotification">
                                {{ __('Click here to re-send the verification email.') }}
                            </flux:link>
                        </flux:text>

                        @if (session('status') === 'verification-link-sent')
                            <flux:text class="mt-2 font-medium !dark:text-green-400 !text-green-600">
                                {{ __('A new verification link has been sent to your email address.') }}
                            </flux:text>
                        @endif
                    </div>
                @endif
            </div>

            <div class="flex items-center gap-4">
                <div class="flex items-center justify-end">
                    <flux:button variant="primary" type="submit" class="w-full" data-test="update-profile-button">
                        {{ __('Save') }}
                    </flux:button>
                </div>

            </div>
        </form>

        @if ($this->showDeleteUser)
            <livewire:pages::settings.delete-user-form />
        @endif
    </x-pages::settings.layout>
</section>
