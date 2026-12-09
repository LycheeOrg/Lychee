<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Models\Extensions;

use App\Constants\PhotoAlbum as PA;
use App\DTO\SortingCriterion;
use App\Enum\ColumnSortingType;
use App\Enum\CullStatus;
use App\Enum\OrderSortingType;
use App\Enum\SizeVariantType;
use App\Exceptions\Internal\InvalidOrderDirectionException;
use App\Exceptions\InvalidPropertyException;
use App\Models\Photo;
use App\Models\SizeVariant;
use App\Repositories\ConfigManager;
use App\Services\ThumbProtection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\JoinClause;

class Thumb
{
	public string $id;
	public string $mime_type;
	public ?string $placeholderUrl;
	/** Owner of the cover photo, `null` when the row was read without it. */
	public ?int $owner_id;
	/** Whether the cover photo has a medium: part of the protected predicate. */
	public bool $has_medium;

	/**
	 * On v8 the path stays hidden unless {@see ThumbProtection} decided the
	 * cover is not protected for this viewer (Feature 121, FR-121-08 C2).
	 */
	public ?string $thumbUrl {
		get => $this->thumb_variant->urlFor(resolve(ThumbProtection::class)->isProtected($this->id));
	}

	public ?string $thumb2xUrl {
		get => $this->thumb2x_variant?->urlFor(resolve(ThumbProtection::class)->isProtected($this->id));
	}

	protected function __construct(
		string $id,
		string $mime_type,
		private readonly SizeVariant $thumb_variant,
		private readonly ?SizeVariant $thumb2x_variant,
		?string $placeholder_url,
		?int $owner_id,
		bool $has_medium,
	) {
		$this->id = $id;
		$this->mime_type = $mime_type;
		$this->placeholderUrl = $placeholder_url;
		$this->owner_id = $owner_id;
		$this->has_medium = $has_medium;
	}

	/**
	 * Restricts the given relation for size variants such that only the
	 * necessary variants for a thumbnail are selected, plus `medium`, whose
	 * presence the protected predicate needs (Feature 121).
	 *
	 * @param HasMany<SizeVariant,Photo> $relation
	 *
	 * @return HasMany<SizeVariant,Photo>
	 */
	public static function sizeVariantsFilter(HasMany $relation): HasMany
	{
		$sv_album_thumbs = [SizeVariantType::SMALL, SizeVariantType::SMALL2X, SizeVariantType::THUMB, SizeVariantType::THUMB2X, SizeVariantType::PLACEHOLDER, SizeVariantType::MEDIUM];

		return $relation->whereIn('type', $sv_album_thumbs);
	}

	/**
	 * Whether the query joins `photo_album` on the photo, which the album-row
	 * ordering reads (an explicit cover only filters on the photo id).
	 *
	 * @template TDeclaringModel of \Illuminate\Database\Eloquent\Model
	 * @template TResult
	 *
	 * @param Relation<Photo,TDeclaringModel,TResult>|Builder<Photo> $photo_queryable
	 */
	private static function joinsPhotoAlbum(Relation|Builder $photo_queryable): bool
	{
		$base = $photo_queryable instanceof Relation ? $photo_queryable->getBaseQuery() : $photo_queryable->getQuery();

		return array_any($base->joins ?? [], fn (JoinClause $join): bool => PA::isJoinedToPhoto($join));
	}

	/**
	 * Creates a thumb by using the best rated photo from the given queryable.
	 *
	 * Note, this method assumes that the relation is already restricted
	 * such that it only returns photos which the current user may see.
	 *
	 * @template TDeclaringModel of \Illuminate\Database\Eloquent\Model
	 * @template TResult
	 *
	 * @param Relation<Photo,TDeclaringModel,TResult>|Builder<Photo> $photo_queryable the relation to or query for {@link Photo} which is used to pick a thumb
	 * @param SortingCriterion                                       $sorting         the sorting criterion
	 * @param string|null                                            $album_id        the regular album whose rows (and its descendants') the query joins: its own
	 *                                                                                row decides the highlight (Feature 129, FR-129-05); null reads the photo's
	 *
	 * @return Thumb|null the created thumbnail; null if the relation is empty
	 *
	 * @throws InvalidPropertyException thrown, if $sortingOrder neither
	 *                                  equals `desc` nor `asc`
	 */
	public static function createFromQueryable(Relation|Builder $photo_queryable, SortingCriterion $sorting, ?string $album_id = null): ?Thumb
	{
		try {
			$photo_queryable = $photo_queryable->withOnly(['size_variants' => (fn ($r): \Illuminate\Database\Eloquent\Relations\HasMany => self::sizeVariantsFilter($r))]);

			$decorator = new SortingDecorator($photo_queryable);
			if ($album_id !== null && self::joinsPhotoAlbum($photo_queryable)) {
				// Feature 129, FR-129-05: rejected photos are never the automatic cover, whatever the edition (Q-129-26).
				$photo_queryable->where(PA::CULL_STATUS, '<>', CullStatus::REJECTED->value);
				// Each joined row ranks on its own highlight (Q-129-27).
				$decorator->orderAlbumPhotosBy(ColumnSortingType::IS_HIGHLIGHTED, OrderSortingType::DESC)->orderAlbumPhotosBy($sorting->column, $sorting->order);
			} else {
				$decorator->orderPhotosBy(ColumnSortingType::IS_HIGHLIGHTED, OrderSortingType::DESC)->orderPhotosBy($sorting->column, $sorting->order);
			}
			$decorator->applyOrdering();

			/** @var Photo|null $cover */
			$cover = $photo_queryable->select(['photos.id', 'photos.mime_type', 'photos.owner_id'])->first();

			return self::createFromPhoto($cover);
			// @codeCoverageIgnoreStart
		} catch (InvalidOrderDirectionException $e) {
			throw new InvalidPropertyException('Sorting order invalid', $e);
		}
		// @codeCoverageIgnoreEnd
	}

	/**
	 * Creates a thumb by using the best rated photo from the given queryable.
	 * In other words, same as above but this time we pick a random image instead.
	 *
	 * Note, this method assumes that the relation is already restricted
	 * such that it only returns photos which the current user may see.
	 *
	 * @template TDeclaringModel of \Illuminate\Database\Eloquent\Model
	 * @template TResult
	 *
	 * @param Relation<Photo,TDeclaringModel,TResult>|Builder<Photo> $photo_queryable the relation to or query for {@link Photo} which is used to pick a thumb
	 *
	 * @return Thumb|null the created thumbnail; null if the relation is empty
	 *
	 * @throws InvalidPropertyException thrown, if $sortingOrder neither
	 *                                  equals `desc` nor `asc`
	 *
	 * @codeCoverageIgnore We don't need to test that one.
	 * Note that the inRandomOrder maybe slower than fetching length + random int.
	 */
	public static function createFromRandomQueryable(Relation|Builder $photo_queryable): ?Thumb
	{
		try {
			/** @var Photo|null $cover */
			$cover = $photo_queryable
				->withOnly(['size_variants' => (fn ($r): \Illuminate\Database\Eloquent\Relations\HasMany => self::sizeVariantsFilter($r))])
				->inRandomOrder()
				->select(['photos.id', 'photos.mime_type', 'photos.owner_id'])
				->first();

			return self::createFromPhoto($cover);
		} catch (\InvalidArgumentException $e) {
			throw new InvalidPropertyException('Sorting order invalid', $e);
		}
	}

	/**
	 * Creates a thumbnail from the given photo.
	 *
	 * @param Photo|null $photo the photo
	 *
	 * @return Thumb|null the created thumbnail or null if null has been passed
	 */
	public static function createFromPhoto(?Photo $photo): ?Thumb
	{
		if ($photo === null) {
			// @codeCoverageIgnoreStart
			return null;
			// @codeCoverageIgnoreEnd
		}

		$thumb = $photo->size_variants->getSmall() ?? $photo->size_variants->getThumb();
		if ($thumb === null) {
			// @codeCoverageIgnoreStart
			return null;
			// @codeCoverageIgnoreEnd
		}

		$thumb2x = $photo->size_variants->getSmall() !== null
			? $photo->size_variants->getSmall2x()
			: $photo->size_variants->getThumb2x();

		$config_manager = app(ConfigManager::class);
		$placeholder = ($config_manager->getValueAsBool('low_quality_image_placeholder'))
			? $photo->size_variants->getPlaceholder()
			// @codeCoverageIgnoreStart
			: null;
		// @codeCoverageIgnoreEnd

		// Read without the strict-mode guard: a row selected without
		// `owner_id` counts as not owned (deny by default).
		$owner_id = $photo->getAttributes()['owner_id'] ?? null;

		return new self(
			$photo->id,
			$photo->mime_type,
			$thumb,
			$thumb2x,
			$placeholder?->url,
			$owner_id === null ? null : (int) $owner_id,
			$photo->size_variants->hasMedium(),
		);
	}
}