<?php

namespace App\Http\Requests\Fees;

use App\Rules\ExistsInBranch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Taking money at the counter.
 *
 * The first of the money paths converted under W14. Two things this buys beyond tidiness:
 * the rules can be unit-tested without an HTTP round trip, and `php artisan api:contract` can
 * describe the request body — which it deliberately refuses to guess for inline
 * `$request->validate()` calls, so the contract a React Native client is built against has been
 * silent about payloads until now.
 *
 * Authorisation is the route's (`permission:fees.manage`); a Form Request that re-answered it
 * would be a second place for the two to disagree.
 */
class StoreFeeCollectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'student_id' => ['required', 'integer', new ExistsInBranch('students')],
            'paid_at' => ['nullable', 'date'],
            'payment_method' => ['required', Rule::in(['cash', 'bank', 'mobile_banking', 'cheque'])],
            'note' => ['nullable', 'string', 'max:255'],
            // Capped: a receipt covers a student's instalments, not an unbounded list.
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.student_fee_id' => ['required', 'integer', new ExistsInBranch('student_fees')],
            'items.*.amount' => ['required', 'numeric', 'min:0.01'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'items.required' => 'Choose at least one fee to collect against.',
            'items.*.amount.min' => 'A collected amount must be greater than zero.',
        ];
    }
}
