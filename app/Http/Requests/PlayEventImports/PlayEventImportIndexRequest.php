<?php

declare(strict_types=1);

namespace App\Http\Requests\PlayEventImports;

use App\Http\Requests\ApiFormRequest;
use App\Http\Requests\Concerns\PlayEventImports\AppliesPlayEventImportFilters;
use App\Models\PlayEventImport;
use Illuminate\Contracts\Validation\Validator;

/**
 * Validates and authorises Play Event import index requests.
 */
final class PlayEventImportIndexRequest extends ApiFormRequest
{
    /*
    |--------------------------------------------------------------------------
    | Traits
    |--------------------------------------------------------------------------
    */

    use AppliesPlayEventImportFilters;

    /*
    |--------------------------------------------------------------------------
    | Authorisation
    |--------------------------------------------------------------------------
    */

    /**
     * Determine whether the User is authorised to make this request.
     *
     * @return bool true when the User may list import rows
     */
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', PlayEventImport::class) === true;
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
        return $this->playEventImportFilterRules();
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
        $this->validatePlayEventImportFilterKeys($validator);
        $this->validateFieldsKeys($validator);
        $this->validateFieldsQueryParam($validator, 'play_event_imports');
        $this->validateFieldsQueryParam($validator, 'users');
        $this->validateIncludeQueryParam($validator);
        $this->validateSortQueryParam($validator);
    }
}
