<?php

declare(strict_types=1);

namespace App\Http\Requests\PlayEvents;

use App\Http\Requests\ApiFormRequest;
use App\Http\Requests\Concerns\PlayEvents\AppliesPlayEventFilters;
use App\Models\PlayEvent;
use Illuminate\Contracts\Validation\Validator;

/**
 * Validates and authorises Play Event index requests.
 */
final class PlayEventIndexRequest extends ApiFormRequest
{
    /*
    |--------------------------------------------------------------------------
    | Traits
    |--------------------------------------------------------------------------
    */

    use AppliesPlayEventFilters;

    /*
    |--------------------------------------------------------------------------
    | Authorisation
    |--------------------------------------------------------------------------
    */

    /**
     * Determine whether the User is authorised to make this request.
     *
     * @return bool true when the User may list Play Events
     */
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', PlayEvent::class) === true;
    }

    /*
    |--------------------------------------------------------------------------
    | Validation Rules
    |--------------------------------------------------------------------------
    */

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return $this->playEventFilterRules();
    }

    /*
    |--------------------------------------------------------------------------
    | Validator Hooks
    |--------------------------------------------------------------------------
    */

    /**
     * Run allow-list validation for the request's query params.
     *
     * @param  Validator $validator the validator under extension
     * @return void
     */
    public function withValidator(Validator $validator): void
    {
        $this->validatePlayEventFilterKeys($validator);
        $this->validateFieldsKeys($validator);
        $this->validateFieldsQueryParam($validator, 'play_events');
        $this->validateFieldsQueryParam($validator, 'members');
        $this->validateIncludeQueryParam($validator);
        $this->validateSortQueryParam($validator);
    }
}
