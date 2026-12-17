<?php

declare(strict_types=1);

namespace App\Http\Requests\PlayEventImports;

use App\Http\Requests\ApiFormRequest;
use App\Models\PlayEvent;

/**
 * Validates and authorises a club-export upload.
 *
 * A rejection here does not call the import Action, so no audit row is written.
 * That is distinct from a file the Action cannot parse, which writes a `failed` row.
 */
final class StorePlayEventImportRequest extends ApiFormRequest
{
    /*
    |--------------------------------------------------------------------------
    | Authorisation
    |--------------------------------------------------------------------------
    */

    /**
     * Determine whether the User is authorised to make this request.
     *
     * @return bool true when the User may import Play Events
     */
    public function authorize(): bool
    {
        return $this->user()?->can('import', PlayEvent::class) === true;
    }

    /*
    |--------------------------------------------------------------------------
    | Validation Rules
    |--------------------------------------------------------------------------
    */

    /**
     * Get the validation rules that apply to the request.
     *
     * `max` is kilobytes. 1024 KB is the timeout stand-in: the upload is
     * synchronous and this slice makes no outbound call.
     *
     * @return array<string, array<int, mixed>> the upload rules
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'extensions:csv,txt', 'max:1024'],
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Validation Messages
    |--------------------------------------------------------------------------
    */

    /**
     * Title Case messages for the upload field.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'File Is Required',
            'file.file' => 'File Is Required',
            'file.extensions' => 'File Must Be a CSV or TXT File',
            'file.max' => 'File Must Be at Most 1024 KB',
        ];
    }
}
