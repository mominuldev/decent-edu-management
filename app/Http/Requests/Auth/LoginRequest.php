<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Staff sign in with an email address; students and guardians with a username, because most of
     * them have no email address to sign in with. One field carries either — which table the
     * credential belongs to is the server's problem, not something the login form should have to
     * ask about.
     *
     * `email` is still accepted so existing clients (and the mobile app) keep working.
     */
    public function rules(): array
    {
        return [
            'login' => ['required_without:email', 'string', 'max:190'],
            'email' => ['required_without:login', 'string', 'max:190'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ];
    }

    public function identifier(): string
    {
        return trim((string) ($this->input('login') ?? $this->input('email')));
    }

    /** Report failures against the field the client actually sent. */
    public function identifierField(): string
    {
        return $this->filled('login') ? 'login' : 'email';
    }
}
