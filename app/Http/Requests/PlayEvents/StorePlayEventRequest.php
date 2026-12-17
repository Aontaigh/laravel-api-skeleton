<?php

declare(strict_types=1);

namespace App\Http\Requests\PlayEvents;

use App\Http\Requests\ApiFormRequest;
use App\Models\PlayEvent;
use App\Rules\PlayEventRuleSet;

/**
 * Validates and authorises recording one Play Event.
 */
final class StorePlayEventRequest extends ApiFormRequest
{
    /*
    |--------------------------------------------------------------------------
    | Authorisation
    |--------------------------------------------------------------------------
    */

    /**
     * Determine whether the User is authorised to make this request.
     *
     * @return bool true when the User may record a Play Event
     */
    public function authorize(): bool
    {
        return $this->user()?->can('create', PlayEvent::class) === true;
    }

    /*
    |--------------------------------------------------------------------------
    | Validation Rules
    |--------------------------------------------------------------------------
    */

    /**
     * Get the validation rules that apply to the request.
     *
     * The rules live on `PlayEventRuleSet` so the import rejects the same rows.
     *
     * @return array<string, array<int, mixed>> the creation payload rules
     */
    public function rules(): array
    {
        return PlayEventRuleSet::rules();
    }

    /*
    |--------------------------------------------------------------------------
    | Validation Messages
    |--------------------------------------------------------------------------
    */

    /**
     * Catalogue messages for this payload.
     *
     * The cell values are read here so a value longer than 64 characters is
     * omitted. Non-string input is treated as empty, and the string rule then
     * fails with the required-column sentence.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        $cells = [];

        foreach (PlayEventRuleSet::COLUMNS as $column) {
            $value = $this->input($column);
            $cells[$column] = is_string($value) ? $value : '';
        }

        return PlayEventRuleSet::messages($cells);
    }
}
