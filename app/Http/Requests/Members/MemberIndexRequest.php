<?php

declare(strict_types=1);

namespace App\Http\Requests\Members;

use App\Http\Requests\ApiFormRequest;
use App\Http\Requests\Concerns\Members\AppliesMemberFilters;
use App\Models\Member;
use Illuminate\Contracts\Validation\Validator;

/**
 * Validates and authorises Member index requests.
 */
final class MemberIndexRequest extends ApiFormRequest
{
    /*
    |--------------------------------------------------------------------------
    | Traits
    |--------------------------------------------------------------------------
    */

    use AppliesMemberFilters;

    /*
    |--------------------------------------------------------------------------
    | Authorisation
    |--------------------------------------------------------------------------
    */

    /**
     * Determine whether the User is authorised to make this request.
     *
     * @return bool true when the User may list Members
     */
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Member::class) === true;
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
        return $this->memberFilterRules();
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
        $this->validateMemberFilterKeys($validator);
        $this->validateFieldsKeys($validator);
        $this->validateFieldsQueryParam($validator, 'members');
        $this->validateIncludeQueryParam($validator);
        $this->validateSortQueryParam($validator);
    }
}
