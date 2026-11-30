<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\ModelFunctions;

use App\Exceptions\Internal\FailedModelAssumptionException;
use App\Models\AccessPermission;
use App\Models\Extensions\Thumb;
use App\Models\Photo;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * The {@see \App\Contracts\Models\AbstractAlbum} properties of the Eloquent
 * albums (Feature 123, ADR-123-01).
 *
 * They are virtual hooks over the attribute store: a declared property would
 * otherwise shadow the attribute that Eloquent's `__get()` and `__set()`
 * reach.
 *
 * An album that is not saved yet has no id, and may have no title: `save()`
 * assigns the id. Laravel reads `id` on such albums itself (a `BelongsTo`
 * builds its constraint from it while a fresh album resolves its
 * `base_class`), so the hooks read `''` there instead of breaking the
 * `string` contract. A saved album without an id or title is a broken
 * invariant and throws.
 *
 * @property Collection<int,Photo>|null            $photos
 * @property Collection<int,AccessPermission>|null $access_permissions
 */
trait HasAbstractAlbumProperties
{
	public string $id {
		get => $this->getAttribute('id') ?? $this->unsavedAlbumValue('id');
		set(string $value) {
			$this->setAttribute('id', $value);
		}
	}

	public string $title {
		get => $this->getAttribute('title') ?? $this->unsavedAlbumValue('title');
		set(string $value) {
			$this->setAttribute('title', $value);
		}
	}

	/**
	 * A relation on {@see \App\Models\Album}, an accessor on
	 * {@see \App\Models\TagAlbum} and {@see \App\Models\PersonAlbum}.
	 */
	public ?Thumb $thumb {
		get => $this->getAttribute('thumb');
	}

	/**
	 * @return Collection<int,Photo>
	 */
	public function get_photos(): Collection
	{
		return $this->photos ?? resolve(Collection::class);
	}

	/**
	 * Same list as {@see \Illuminate\Database\Eloquent\Model::__sleep()},
	 * built without running the hooks above.
	 *
	 * Laravel drops hooked properties from the list, but only after
	 * `get_object_vars()` has read them, and that read runs the get hooks:
	 * the `thumb` hook would load the thumb relation (a query, which fails on
	 * the blank album a `BelongsToMany` pivot keeps) on every serialisation.
	 * An `(array)` cast reads the backing store: it never calls a hook and has
	 * no entry for a virtual property.
	 *
	 * @return list<string>
	 */
	public function __sleep()
	{
		$this->mergeAttributesFromCachedCasts();

		$this->classCastCache = [];
		$this->attributeCastCache = [];
		$this->relationAutoloadCallback = null;
		$this->relationAutoloadContext = null;

		$keys = [];
		foreach (array_keys((array) $this) as $key) {
			// "name" (public), "\0*\0name" (protected), "\0Class\0name" (private):
			// keep what get_object_vars() returns in Model's scope.
			$parts = explode("\0", (string) $key);
			if (count($parts) === 1 || $parts[1] === '*' || $parts[1] === Model::class) {
				$keys[] = $parts[count($parts) - 1];
			}
		}

		return $keys;
	}

	/**
	 * `''` for an album that is not saved yet, see the trait description.
	 *
	 * @throws FailedModelAssumptionException a saved album has no value for `$key`
	 */
	private function unsavedAlbumValue(string $key): string
	{
		if ($this->exists) {
			throw new FailedModelAssumptionException('the saved album ' . static::class . ' has no ' . $key);
		}

		return '';
	}
}
