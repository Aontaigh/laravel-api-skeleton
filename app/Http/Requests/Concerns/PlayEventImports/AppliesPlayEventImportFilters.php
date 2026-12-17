<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns\PlayEventImports;

use App\Enums\PlayEventImportSource;
use App\Http\Requests\Concerns\ParsesFieldsQueryParam;
use App\Http\Requests\Concerns\ParsesIncludeQueryParam;
use App\Http\Requests\Concerns\ParsesSortQueryParam;
use App\Queries\PlayEventImports\PlayEventImportQueryConstraints;
use App\Support\AllowListValidation;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

/**
 * Shared Play Event import index filter rules and typed accessors.
 *
 * @mixin \App\Http\Requests\ApiFormRequest
 */
trait AppliesPlayEventImportFilters
{
    /*
    |--------------------------------------------------------------------------
    | Traits
    |--------------------------------------------------------------------------
    */

    use ParsesFieldsQueryParam;
    use ParsesIncludeQueryParam;
    use ParsesSortQueryParam;

    /*
    |--------------------------------------------------------------------------
    | Query Accessors
    |--------------------------------------------------------------------------
    */

    /**
     * Get the requested `fields[play_event_imports]` columns, or null.
     *
     * @return list<string>|null
     */
    public function importFields(): ?array
    {
        return $this->fieldsFor('play_event_imports');
    }

    /**
     * Get the requested `fields[users]` columns, or null.
     *
     * @return list<string>|null
     */
    public function userFields(): ?array
    {
        return $this->fieldsFor('users');
    }

    /**
     * Exact `filter[source]`, or null when omitted.
     *
     * @return string|null `command` or `upload`, or null when the filter is absent
     */
    public function sourceFilter(): ?string
    {
        if (! $this->safe()->filled('filter.source')) {
            return null;
        }

        return $this->safe()->string('filter.source')->toString();
    }

    /*
    |--------------------------------------------------------------------------
    | Validation Rules
    |--------------------------------------------------------------------------
    */

    /**
     * Rules for the import index query string.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function playEventImportFilterRules(): array
    {
        return [
            'filter' => ['sometimes', 'array'],
            'filter.source' => ['sometimes', 'filled', 'string', Rule::in(PlayEventImportSource::values())],
            'fields' => ['sometimes', 'array'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => [
                'sometimes',
                'integer',
                'min:1',
                'max:'.PlayEventImportQueryConstraints::MAX_PER_PAGE,
            ],
            ...$this->sortQueryParamRules(),
            ...$this->includeQueryParamRules(),
            ...$this->fieldsQueryParamRules('play_event_imports'),
            ...$this->fieldsQueryParamRules('users'),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Allow-list Validation
    |--------------------------------------------------------------------------
    */

    /**
     * Reject `filter[…]` keys outside the allow-list.
     *
     * @param  Validator $validator the validator under extension
     * @return void
     */
    protected function validatePlayEventImportFilterKeys(Validator $validator): void
    {
        $validator->after(function (Validator $check): void {
            /** @var mixed $filter */
            $filter = $this->input('filter', []);

            if (! is_array($filter)) {
                return;
            }

            $unknown = array_diff(array_keys($filter), $this->allowedFilterKeys());

            if ($unknown !== []) {
                $this->recordAllowListHint('filter', $this->allowedFilterKeys());
            }

            foreach ($unknown as $key) {
                $check->errors()->add(
                    "filter.{$key}",
                    AllowListValidation::unsupportedMessage('Unsupported Filter', [$key], $this->allowedFilterKeys()),
                );
            }
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Allow-lists
    |--------------------------------------------------------------------------
    */

    /**
     * Get the `filter[…]` keys this resource accepts.
     *
     * @return list<string>
     */
    protected function allowedFilterKeys(): array
    {
        return ['source'];
    }

    /**
     * Get the columns callers may sort on via `?sort=`.
     *
     * @return list<string>
     */
    protected function allowedSortColumns(): array
    {
        return PlayEventImportQueryConstraints::ALLOWED_SORTS;
    }

    /**
     * Relation keys callers may request via `?include=`.
     *
     * @return list<string>
     */
    protected function allowedIncludeKeys(): array
    {
        return PlayEventImportQueryConstraints::ALLOWED_INCLUDES;
    }

    /**
     * Get the `fields[…]` resource keys this resource accepts.
     *
     * @return list<string>
     */
    protected function allowedFieldsResourceKeys(): array
    {
        return PlayEventImportQueryConstraints::ALLOWED_FIELDS_KEYS;
    }

    /**
     * Get the field allow-list for the given resource key.
     *
     * @param  string       $resourceKey the `fields[…]` key being resolved
     * @return list<string>
     */
    protected function allowedFieldsFor(string $resourceKey): array
    {
        return match ($resourceKey) {
            'play_event_imports' => PlayEventImportQueryConstraints::ALLOWED_FIELDS,
            'users' => PlayEventImportQueryConstraints::USER_FIELDS,
            default => [],
        };
    }
}
