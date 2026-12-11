<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Requests\Person;

use App\Actions\Person\BirthdateFormat;
use App\Contracts\Http\Requests\HasPerson;
use App\DTO\Birthdate;
use App\Http\Requests\BaseApiRequest;
use App\Models\Person;
use App\Policies\AiVisionPolicy;
use App\Rules\BirthdateRule;
use App\Rules\BooleanRequireSupportRule;
use App\Rules\RandomIDRule;
use App\Rules\StringRequireSupportRule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

class UpdatePersonRequest extends BaseApiRequest implements HasPerson
{
	public protected(set) Person $person;

	public protected(set) ?string $name = null;
	public protected(set) ?bool $is_searchable = null;
	/**
	 * The new user_id value, or -1 if user_id was not included in the request.
	 * -1 signals "not provided" since null is a valid value (unlink person from user).
	 */
	public protected(set) ?int $user_id = null;
	/**
	 * Whether the request contains a birthdate field (null clears the birthdate, Feature 128).
	 */
	public protected(set) bool $has_birthdate = false;
	public protected(set) ?Birthdate $birthdate = null;
	public protected(set) ?bool $is_birthdate_hidden = null;
	public protected(set) ?bool $is_age_hidden = null;

	public function authorize(): bool
	{
		// A request that only touches the birthdate fields needs the birthdate right alone (below):
		// the linked user may change their own birthdate in modes where they may not rename (FR-128-04).
		if (!$this->changesOnlyBirthdate() &&
			!Gate::check(AiVisionPolicy::CAN_MANAGE_PERSON, [Person::class, $this->person])) {
			return false;
		}

		if ($this->is_searchable !== null &&
			!Gate::check(AiVisionPolicy::CAN_CHANGE_PERSON_SEARCHABILITY, [Person::class, $this->person])) {
			return false;
		}

		// Only admins may set or clear user_id (null unlinks, so presence is what matters)
		if ($this->hasUserId() && !request()->user()?->may_administrate) {
			return false;
		}

		// Birthdate and its switches: the linked user or admin only (Feature 128, FR-128-04)
		if ($this->changesBirthdate() &&
			!Gate::check(AiVisionPolicy::CAN_EDIT_PERSON_BIRTHDATE, [Person::class, $this->person])) {
			return false;
		}

		return true;
	}

	public function rules(): array
	{
		return [
			'id' => ['required', new RandomIDRule(false)],
			'name' => ['sometimes', 'string', 'max:255'],
			'is_searchable' => ['sometimes', 'boolean'],
			'user_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
			// Supporter Edition feature (FR-128-17): without it, only clearing passes.
			'birthdate' => ['sometimes', 'nullable', new BirthdateRule(), new StringRequireSupportRule(null, $this->verify())],
			'is_birthdate_hidden' => ['sometimes', 'boolean', new BooleanRequireSupportRule(false, $this->verify())],
			'is_age_hidden' => ['sometimes', 'boolean', new BooleanRequireSupportRule(false, $this->verify())],
		];
	}

	protected function prepareForValidation(): void
	{
		/** @disregard */
		$this->merge(['id' => $this->route('id')]);
	}

	protected function processValidatedValues(array $values, array $files): void
	{
		$this->person = Person::findOrFail($values['id']);
		$this->name = $values['name'] ?? null;
		$this->is_searchable = isset($values['is_searchable']) ? static::toBoolean($values['is_searchable']) : null;
		$this->user_id = array_key_exists('user_id', $values) ? ($values['user_id'] === null ? null : (int) $values['user_id']) : -1;
		$this->has_birthdate = array_key_exists('birthdate', $values);
		$this->birthdate = BirthdateFormat::parse($values['birthdate'] ?? null, Carbon::today());
		$this->is_birthdate_hidden = isset($values['is_birthdate_hidden']) ? static::toBoolean($values['is_birthdate_hidden']) : null;
		$this->is_age_hidden = isset($values['is_age_hidden']) ? static::toBoolean($values['is_age_hidden']) : null;
	}

	/**
	 * Whether the request changes the birthdate or one of its switches.
	 */
	private function changesBirthdate(): bool
	{
		return $this->has_birthdate || $this->is_birthdate_hidden !== null || $this->is_age_hidden !== null;
	}

	/**
	 * Whether the request changes the birthdate or its switches, and nothing else.
	 */
	private function changesOnlyBirthdate(): bool
	{
		return $this->changesBirthdate() && $this->name === null && $this->is_searchable === null && !$this->hasUserId();
	}

	/**
	 * Whether the request explicitly contains a user_id field.
	 */
	public function hasUserId(): bool
	{
		return $this->user_id !== -1;
	}
}
