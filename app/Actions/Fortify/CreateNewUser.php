<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        $input['email'] = strtolower(trim($input['email'] ?? ''));

        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        $emailDomain = substr(
            $input['email'],
            strrpos($input['email'], '@') + 1
        );

        $company = Company::where('email_domain', $emailDomain)->first();

        if (! $company) {
            throw ValidationException::withMessages([
                'email' => 'Your email domain is not registered with any company in TRACK.',
            ]);
        }

        $user = User::create([
            'company_id' => $company->id,
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
        ]);

        $user->forceFill([
            'is_super_admin' => $company->id === 1,
            'must_change_password' => true,
        ])->save();

        return $user;
            }
}
