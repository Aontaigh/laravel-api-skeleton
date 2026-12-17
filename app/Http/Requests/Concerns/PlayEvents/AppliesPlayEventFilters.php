<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns\PlayEvents;

use App\Http\Requests\Concerns\ParsesFieldsQueryParam;
use App\Http\Requests\Concerns\ParsesIncludeQueryParam;
use App\Http\Requests\Concerns\ParsesSortQueryParam;
use App\Queries\Members\MemberQueryConstraints;
use App\Queries\PlayEvents\PlayEventQueryConstraints;
use App\Support\AllowListValidation;
use Illuminate\Contracts\Validation\Validator;

/**
 * Shared Play Event index filter rules and typed accessors.
 *
 * @mixin \App\Http\Requests\ApiFormRequest
 */
trait AppliesPlayEventFilters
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
     * Get the requested `fields[play_events]` columns, or null.
     *
     * @return list<string>|null
     */
    public function playEventFields(): ?array
    {
        return $this->fieldsFor('play_events');
    }

    /**
     * Get the requested `fields[members]` columns, or null.
     *
     * @return list<string>|null
     */
    public function memberFields(): ?array
    {
        return $this->fieldsFor('members');
    }

    /**
     * Exact `filter[card]`, or null when omitted.
     *
     * An unknown card is not a 422. The index returns an empty page.
     *
     * @return string|null the card, or null when the filter is absent
     */
    public function cardFilter(): ?string
    {
        if (! $this->safe()->filled('filter.card')) {
            return null;
        }

        return $this->safe()->string('filter.card')->toString();
    }

    /**
     * Exact `filter[club]`, or null when omitted.
     *
     * @return string|null the club, or null when the filter is absent
     */
    public function clubFilter(): ?string
    {
        if (! $this->safe()->filled('filter.club')) {
            return null;
        }

        return $this->safe()->string('filter.club')->toString();
    }

    /*
    |--------------------------------------------------------------------------
    | Validation Rules
    |--------------------------------------------------------------------------
    */

    /**
     * Rules for the Play Event index query string.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function playEventFilterRules(): array
    {
        return [
            'filter' => ['sometimes', 'array'],
            'filter.card' => ['sometimes', 'filled', 'string', 'max:32'],
            'filter.club' => ['sometimes', 'filled', 'string', 'max:16'],
            'fields' => ['sometimes', 'array'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => [
                'sometimes',
                'integer',
                'min:1',
                'max:'.PlayEventQueryConstraints::MAX_PER_PAGE,
            ],
            ...$this->sortQueryParamRules(),
            ...$this->includeQueryParamRules(),
            ...$this->fieldsQueryParamRules('play_events'),
            ...$this->fieldsQueryParamRules('members'),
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
    protected function validatePlayEventFilterKeys(Validator $validator): void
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
        return ['card', 'club'];
    }

    /**
     * Get the columns callers may sort on via `?sort=`.
     *
     * @return list<string>
     */
    protected function allowedSortColumns(): array
    {
        return PlayEventQueryConstraints::ALLOWED_SORTS;
    }

    /**
     * Relation keys callers may request via `?include=`.
     *
     * @return list<string>
     */
    protected function allowedIncludeKeys(): array
    {
        return PlayEventQueryConstraints::ALLOWED_INCLUDES;
    }

    /**
     * Get the `fields[…]` resource keys this resource accepts.
     *
     * @return list<string>
     */
    protected function allowedFieldsResourceKeys(): array
    {
        return PlayEventQueryConstraints::ALLOWED_FIELDS_KEYS;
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
            'play_events' => PlayEventQueryConstraints::ALLOWED_FIELDS,
            'members' => MemberQueryConstraints::ALLOWED_FIELDS,
            default => [],
        };
    }
}
