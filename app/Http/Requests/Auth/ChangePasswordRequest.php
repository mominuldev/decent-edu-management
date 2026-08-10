<?php

namespace App\Http\Requests\Auth;

use App\Models\Portal\PortalUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // `current_password` checks the default guard unless told otherwise, which would
            // compare a parent's password against whichever member of staff shares their id.
            'current_password' => ['required', 'current_password:'.$this->guardName()],
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
    }

    private function guardName(): string
    {
        return $this->user() instanceof PortalUser ? 'portal' : 'web';
    }
}
