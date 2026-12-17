<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Models\Extensions;

use App\Constants\RandomID;
use App\Contracts\Models\AbstractAlbum;
use App\Contracts\Models\HasRandomID;
use App\DTO\EffectiveAccessPermission;
use App\DTO\PhotoSortingCriterion;
use App\Enum\PhotoLayoutType;
use App\Enum\TimelinePhotoGranularity;
use App\Exceptions\Internal\FailedModelAssumptionException;
use App\Models\AccessPermission;
use App\Models\BaseAlbumImpl;
use App\Models\Photo;
use App\Models\Statistics;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;

/**
 * Interface BaseAlbum.
 *
 * This is the common interface for all albums which can be created and
 * deleted by a user at runtime or more accurately which can be persisted
 * to the DB.
 *
 * @property string                           $title_base
 * @property int                              $title_index
 * @property string|null                      $slug
 * @property Carbon                           $created_at
 * @property Carbon                           $updated_at
 * @property Carbon|null                      $published_at
 * @property string|null                      $published_at_orig_tz
 * @property string|null                      $description
 * @property bool                             $is_nsfw
 * @property bool|null                        $is_date_scrubber_enabled
 * @property bool|null                        $is_comments_enabled
 * @property bool|null                        $is_guest_comments_enabled
 * @property bool                             $is_pinned
 * @property string|null                      $copyright
 * @property PhotoLayoutType|null             $photo_layout
 * @property TimelinePhotoGranularity         $photo_timeline
 * @property int                              $owner_id
 * @property User                             $owner
 * @property Collection<int,AccessPermission> $access_permissions
 * @property Carbon|null                      $min_taken_at
 * @property Carbon|null                      $max_taken_at
 * @property PhotoSortingCriterion|null       $photo_sorting
 * @property BaseAlbumImpl                    $base_class
 * @property Collection<int,Photo>|null       $photos
 */
abstract class BaseAlbum extends Model implements AbstractAlbum, HasRandomID
{
	use HasBidirectionalRelationships;
	use ForwardsToParentImplementation, ThrowsConsistentExceptions {
		ForwardsToParentImplementation::delete insteadof ThrowsConsistentExceptions;
	}

	/**
	 * @var string The type of the primary key
	 */
	protected $keyType = RandomID::ID_TYPE;

	/**
	 * Indicates if the model's primary key is auto-incrementing.
	 *
	 * @var bool
	 */
	public $incrementing = false;

	/*
	 * The {@see AbstractAlbum} properties of the Eloquent albums (Feature 123,
	 * ADR-123-01). Declared here and not in a trait: PHP 8.4 cannot compose a
	 * trait's hooked property with the same property of an implemented
	 * interface ("Conflict resolution between hooked properties is currently
	 * not supported").
	 *
	 * They are virtual hooks over the attribute store: a declared property
	 * would otherwise shadow the attribute that Eloquent's `__get()` and
	 * `__set()` reach. An album that is not saved yet has no id, and may have
	 * no title: `save()` assigns the id. Laravel reads `id` on such albums
	 * itself (a `BelongsTo` builds its constraint from it while a fresh album
	 * resolves its `base_class`), so the hooks read `''` there instead of
	 * breaking the `string` contract. A saved album without an id or title is
	 * a broken invariant and throws.
	 */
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
	public function __sleep(): array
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
	 * `''` for an album that is not saved yet, see {@see self::$id}.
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

	/**
	 * @return BelongsTo<BaseAlbumImpl,$this>
	 */
	public function base_class(): BelongsTo
	{
		return $this->belongsTo(BaseAlbumImpl::class, 'id', 'id');
	}

	/**
	 * Returns the relationship between an album and its owner.
	 *
	 * @return BelongsTo<User,BaseAlbumImpl>
	 */
	public function owner(): BelongsTo
	{
		return $this->base_class->owner();
	}

	/**
	 * Returns the relationship between an album and all users with whom
	 * this album is shared.
	 *
	 * @return BelongsToMany<User,BaseAlbumImpl>
	 */
	public function shared_with(): BelongsToMany
	{
		return $this->base_class->shared_with();
	}

	/**
	 * Returns the relationship between an album and its associated permissions.
	 *
	 * @return HasMany<AccessPermission,BaseAlbumImpl>
	 */
	public function access_permissions(): HasMany
	{
		return $this->base_class->access_permissions();
	}

	/**
	 * Returns the relationship between an album and its associated current user permissions.
	 */
	public function current_user_permissions(): EffectiveAccessPermission|null
	{
		return $this->base_class->current_user_permissions();
	}

	/**
	 * Returns the relationship between an album and its associated public permissions.
	 */
	public function public_permissions(): AccessPermission|null
	{
		return $this->base_class->public_permissions();
	}

	/**
	 * Returns the relationship between an album and its associated statistics.
	 *
	 * @return HasOne<Statistics,BaseAlbumImpl>
	 */
	public function statistics(): HasOne
	{
		return $this->base_class->statistics();
	}

	/**
	 * @return Relation<\App\Models\Photo,AbstractAlbum&Model,Collection<int,\App\Models\Photo>>
	 */
	abstract public function photos(): Relation;

	/**
	 * Returns the criterion acc. to which **photos** inside the album shall be sorted.
	 *
	 * @return PhotoSortingCriterion the attribute acc. to which **photos** inside the album shall be sorted
	 */
	public function getEffectivePhotoSorting(): PhotoSortingCriterion
	{
		return $this->photo_sorting ?? PhotoSortingCriterion::createDefault();
	}
}