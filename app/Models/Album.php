<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Models;

use App\Actions\Album\Delete;
use App\Assets\Features;
use App\DTO\AlbumSortingCriterion;
use App\DTO\EffectiveAccessPermission;
use App\Enum\AlbumTitleColor;
use App\Enum\AlbumTitlePosition;
use App\Enum\AspectRatioType;
use App\Enum\ColumnSortingType;
use App\Enum\LicenseType;
use App\Enum\OrderSortingType;
use App\Enum\RejectedPhotosVisibility;
use App\Enum\StorageDiskType;
use App\Enum\TimelineAlbumGranularity;
use App\Exceptions\ConfigurationKeyMissingException;
use App\Exceptions\Internal\QueryBuilderException;
use App\Exceptions\MediaFileOperationException;
use App\Exceptions\ModelDBException;
use App\Jobs\UploadTrackToS3Job;
use App\Models\Builders\AlbumBuilder;
use App\Models\Extensions\BaseAlbum;
use App\Models\Extensions\ToArrayThrowsNotImplemented;
use App\Relations\HasAlbumThumb;
use App\Relations\HasManyChildAlbums;
use App\Relations\HasManyChildPhotos;
use App\Relations\HasManyPhotosRecursively;
use App\Repositories\ConfigManager;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder as BaseBuilder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Kalnoy\Nestedset\Collection as NSCollection;
use Kalnoy\Nestedset\Contracts\Node;
use Kalnoy\Nestedset\DescendantsRelation;
use Kalnoy\Nestedset\NodeTrait;

/**
 * App\Models\Album.
 *
 * @property string                        $id
 * @property string|null                   $parent_id
 * @property Album|null                    $parent
 * @property Collection<int,Album>         $children
 * @property int                           $num_children                  The number of children.
 * @property Collection<int,Photo>         $all_photos
 * @property int                           $num_photos                    The number of photos in this album (excluding photos in subalbums).
 * @property Carbon|null                   $max_taken_at                  Maximum taken_at timestamp of all photos in album and descendants.
 * @property Carbon|null                   $min_taken_at                  Minimum taken_at timestamp of all photos in album and descendants.
 * @property string|null                   $auto_cover_id_max_privilege   Automatically selected cover photo ID (admin/owner view).
 * @property Photo|null                    $max_privilege_cover
 * @property string|null                   $auto_cover_id_least_privilege Automatically selected cover photo ID (most restrictive view).
 * @property Photo|null                    $min_privilege_cover
 * @property LicenseType                   $license
 * @property string|null                   $album_sorting_col
 * @property string|null                   $album_sorting_order
 * @property string|null                   $bucket_key                    Granularity-free bucket key for the parent's sort column (FR-092-04).
 * @property string|null                   $cover_id
 * @property Photo|null                    $cover
 * @property string|null                   $header_id
 * @property Photo|null                    $header
 * @property AlbumSizeStatistics|null      $sizeStatistics                Pre-computed size statistics for this album.
 * @property Collection<int,Track>         $tracks
 * @property Track|null                    $primaryTrack
 * @property string|null                   $track_url                     Back-compat accessor (FR-055-09): resolves to primaryTrack's URL.
 * @property AspectRatioType|null          $album_thumb_aspect_ratio
 * @property RejectedPhotosVisibility|null $rejected_photos_visibility    Feature 129: hide-rejected override, null = instance config.
 * @property TimelineAlbumGranularity      $album_timeline
 * @property int                           $_lft
 * @property int                           $_rgt
 * @property BaseAlbumImpl                 $base_class
 * @property User|null                     $owner
 * @property bool                          $is_recursive_nsfw             The album or one of its ancestors is NSFW; kept by {@see \App\Actions\Album\SyncRecursiveNsfw}.
 * @property Collection<int,Tag>           $tags
 *
 * @method static AlbumBuilder|Album query()                                        Begin querying the model.
 * @method static AlbumBuilder|Album with(array<array-key,mixed>|string $relations) Begin querying the model with eager loading.
 * @method        AlbumBuilder|Album newModelQuery()                                Get a new, "pure" query builder for the model's table without any scopes, eager loading, etc.
 * @method        AlbumBuilder|Album newQuery()                                     Get a new query builder for the model's table.
 *
 * @property Collection<int,AccessPermission> $access_permissions
 * @property int|null                         $access_permissions_count
 * @property EffectiveAccessPermission|null   $current_user_permissions
 * @property AccessPermission|null            $public_permissions
 * @property Collection<int,User>             $shared_with
 * @property int|null                         $shared_with_count
 *
 * @method static AlbumBuilder|Album  addSelect($column)
 * @method static NSCollection<Album> all($columns = ['*'])
 * @method static AlbumBuilder|Album  ancestorsAndSelf($id, string[] $columns = [])
 * @method static AlbumBuilder|Album  ancestorsOf($id, string[] $columns = [])
 * @method static AlbumBuilder|Album  applyNestedSetScope(?string $table = null)
 * @method static AlbumBuilder|Album  countErrors()
 * @method static AlbumBuilder|Album  d()
 * @method static AlbumBuilder|Album  defaultOrder(string $dir = 'asc')
 * @method static AlbumBuilder|Album  descendantsAndSelf($id, string[] $columns = [])
 * @method static AlbumBuilder|Album  descendantsOf($id, string[] $columns = [], $andSelf = false)
 * @method static AlbumBuilder|Album  fixSubtree($root)
 * @method static AlbumBuilder|Album  fixTree($root = null)
 * @method static NSCollection<Album> get($columns = ['*'])
 * @method static AlbumBuilder|Album  getNodeData($id, $required = false)
 * @method static AlbumBuilder|Album  getPlainNodeData($id, $required = false)
 * @method static AlbumBuilder|Album  getTotalErrors()
 * @method static AlbumBuilder|Album  hasChildren()
 * @method static AlbumBuilder|Album  hasParent()
 * @method static AlbumBuilder|Album  isBroken()
 * @method static AlbumBuilder|Album  join(string $table, string $first, string $operator = null, string $second = null, string $type = 'inner', string $where = false)
 * @method static AlbumBuilder|Album  joinSub($query, $as, $first, $operator = null, $second = null, $type = 'inner', $where = false)
 * @method static AlbumBuilder|Album  leaves(string[] $columns = [])
 * @method static AlbumBuilder|Album  leftJoin(string $table, string $first, string $operator = null, string $second = null)
 * @method static AlbumBuilder|Album  makeGap(int $cut, int $height)
 * @method static AlbumBuilder|Album  moveNode($key, $position)
 * @method static AlbumBuilder|Album  orWhereAncestorOf(bool $id, bool $andSelf = false)
 * @method static AlbumBuilder|Album  orWhereDescendantOf($id)
 * @method static AlbumBuilder|Album  orWhereNodeBetween($values)
 * @method static AlbumBuilder|Album  orWhereNotDescendantOf($id)
 * @method static AlbumBuilder|Album  orderBy($column, $direction = 'asc')
 * @method static AlbumBuilder|Album  rebuildSubtree($root, array<array-key,mixed> $data, $delete = false)
 * @method static AlbumBuilder|Album  rebuildTree(array<array-key,mixed> $data, $delete = false, $root = null)
 * @method static AlbumBuilder|Album  reversed()
 * @method static AlbumBuilder|Album  root(string[] $columns = [])
 * @method static AlbumBuilder|Album  select($columns = [])
 * @method static AlbumBuilder|Album  whereAncestorOf($id, $andSelf = false, $boolean = 'and')
 * @method static AlbumBuilder|Album  whereAncestorOrSelf($id)
 * @method static AlbumBuilder|Album  whereCoverId($value)
 * @method static AlbumBuilder|Album  whereDescendantOf($id, $boolean = 'and', $not = false, $andSelf = false)
 * @method static AlbumBuilder|Album  whereDescendantOrSelf(string $id, string $boolean = 'and', string $not = false)
 * @method static AlbumBuilder|Album  whereId($value)
 * @method static AlbumBuilder|Album  whereIn(string $column, string $values, string $boolean = 'and', string $not = false)
 * @method static AlbumBuilder|Album  whereIsAfter($id, $boolean = 'and')
 * @method static AlbumBuilder|Album  whereIsBefore($id, $boolean = 'and')
 * @method static AlbumBuilder|Album  whereIsLeaf()
 * @method static AlbumBuilder|Album  whereIsRoot()
 * @method static AlbumBuilder|Album  whereLft($value)
 * @method static AlbumBuilder|Album  whereLicense($value)
 * @method static AlbumBuilder|Album  whereNodeBetween($values, $boolean = 'and', $not = false)
 * @method static AlbumBuilder|Album  whereNotDescendantOf($id)
 * @method static AlbumBuilder|Album  whereNotIn(string $column, string $values, string $boolean = 'and')
 * @method static AlbumBuilder|Album  whereParentId($value)
 * @method static AlbumBuilder|Album  whereRgt($value)
 * @method static AlbumBuilder|Album  whereTrackShortPath($value)
 * @method static AlbumBuilder|Album  withDepth(string $as = 'depth')
 * @method static AlbumBuilder|Album  withoutRoot()
 *
 * @implements Node<Album>
 */
class Album extends BaseAlbum implements Node
{
	/** @phpstan-use NodeTrait<Album,string> */
	use NodeTrait;
	use ToArrayThrowsNotImplemented;
	/** @phpstan-use HasFactory<\Database\Factories\AlbumFactory> */
	use HasFactory;

	/**
	 * The model's attributes.
	 *
	 * We must list all attributes explicitly here, otherwise the attributes
	 * of a new model will accidentally be set on the parent class.
	 * The trait {@link \App\Models\Extensions\ForwardsToParentImplementation}
	 * only works properly, if it knows which attributes belong to the parent
	 * class and which attributes belong to the child class.
	 *
	 * @var array<string, mixed>
	 */
	protected $attributes = [
		'id' => null,
		'parent_id' => null,
		'album_timeline' => null,
		'license' => 'none',
		'cover_id' => null,
		'header_id' => null,
		'album_thumb_aspect_ratio' => null,
		'_lft' => null,
		'_rgt' => null,
		'album_sorting_col' => null,
		'album_sorting_order' => null,
		'max_taken_at' => null,
		'min_taken_at' => null,
		'num_children' => 0,
		'num_photos' => 0,
		'header_photo_focus' => null,
		'auto_cover_id_max_privilege' => null,
		'auto_cover_id_least_privilege' => null,
		'is_recursive_nsfw' => false,
		'rejected_photos_visibility' => null,
	];

	/**
	 * @var array<string, string>
	 */
	protected $casts = [
		'min_taken_at' => 'datetime',
		'max_taken_at' => 'datetime',
		'num_children' => 'integer',
		'num_photos' => 'integer',
		'auto_cover_id_max_privilege' => 'string',
		'auto_cover_id_least_privilege' => 'string',
		'is_recursive_nsfw' => 'boolean',
		'header_photo_focus' => 'array',
		'album_thumb_aspect_ratio' => AspectRatioType::class,
		'title_color' => AlbumTitleColor::class,
		'title_position' => AlbumTitlePosition::class,
		'album_timeline' => TimelineAlbumGranularity::class,
		'rejected_photos_visibility' => RejectedPhotosVisibility::class,
		'_lft' => 'integer',
		'_rgt' => 'integer',
	];

	/**
	 * The default eager loads, which all fetch photos: the covers and the thumb.
	 * A query that only needs the album itself drops them with `without()`.
	 */
	public const DEFAULT_PHOTO_RELATIONS = [
		'cover', 'cover.size_variants',
		'min_privilege_cover', 'min_privilege_cover.size_variants',
		'max_privilege_cover', 'max_privilege_cover.size_variants',
		'thumb',
	];

	/**
	 * The relationships that should always be eagerly loaded by default.
	 */
	protected $with = self::DEFAULT_PHOTO_RELATIONS;

	/**
	 * Return the relationship between this album and photos which are
	 * direct children of this album.
	 *
	 * @phpstan-ignore method.childReturnType, method.childReturnType
	 */
	public function photos(): HasManyChildPhotos
	{
		return new HasManyChildPhotos($this);
	}

	/**
	 * Returns the relationship between this album and all photos incl.
	 * photos which are recursive children of this album.
	 */
	/**
	 * @param bool $include_nsfw if false, photos in sensitive sub-albums are left out
	 */
	public function all_photos(bool $include_nsfw = true): HasManyPhotosRecursively
	{
		return new HasManyPhotosRecursively($this, $include_nsfw);
	}

	public function thumb(): HasAlbumThumb
	{
		return new HasAlbumThumb($this);
	}

	/**
	 * Returns the relationship between an album and the tags directly
	 * assigned to it (album-level metadata, unrelated to the tags of the
	 * photos it contains and unrelated to {@link TagAlbum::tags()} which
	 * defines photo-matching criteria for a tag album).
	 *
	 * @return BelongsToMany<Tag,$this>
	 */
	public function tags(): BelongsToMany
	{
		return $this->belongsToMany(
			Tag::class,
			'albums_tags',
			'album_id',
			'tag_id',
		);
	}

	/**
	 * Return the relationship between an album and its sub-albums.
	 */
	public function children(): HasManyChildAlbums
	{
		return new HasManyChildAlbums($this);
	}

	/**
	 * Get query for descendants of the node.
	 *
	 * @return DescendantsRelation<Album>
	 *
	 * @throws QueryBuilderException
	 */
	public function descendants(): DescendantsRelation
	{
		try {
			/** @var DescendantsRelation<Album> */
			return new DescendantsRelation($this->newQuery(), $this);
			// @codeCoverageIgnoreStart
		} catch (\Throwable $e) {
			throw new QueryBuilderException($e);
		}
		// @codeCoverageIgnoreEnd
	}

	/**
	 * Return the relationship between an album and its cover.
	 *
	 * @return HasOne<Photo,$this>
	 */
	public function cover(): HasOne
	{
		return $this->hasOne(Photo::class, 'id', 'cover_id');
	}

	/**
	 * Return the relationship between an album and its min-privilege cover.
	 *
	 * @return HasOne<Photo,$this>
	 */
	public function min_privilege_cover(): HasOne
	{
		return $this->hasOne(Photo::class, 'id', 'auto_cover_id_least_privilege');
	}

	/**
	 * Return the relationship between an album and its max-privilege cover.
	 *
	 * @return HasOne<Photo,$this>
	 */
	public function max_privilege_cover(): HasOne
	{
		return $this->hasOne(Photo::class, 'id', 'auto_cover_id_max_privilege');
	}

	/**
	 * Return the relationship between an album and its header.
	 *
	 * @return HasOne<Photo,$this>
	 */
	public function header(): HasOne
	{
		return $this->hasOne(Photo::class, 'id', 'header_id');
	}

	/**
	 * Return the relationship between an album and its size statistics.
	 *
	 * @return HasOne<AlbumSizeStatistics,$this>
	 */
	public function sizeStatistics(): HasOne
	{
		return $this->hasOne(AlbumSizeStatistics::class, 'album_id', 'id');
	}

	/**
	 * Return the relationship between an album and all its tracks, ordered by upload order.
	 *
	 * @return HasMany<Track,$this>
	 */
	public function tracks(): HasMany
	{
		return $this->hasMany(Track::class, 'album_id', 'id')->orderBy('id');
	}

	/**
	 * Return the relationship between an album and its primary track.
	 *
	 * No `ofMany`/`oldestOfMany` construct is used (Q-055-10): `is_primary` is
	 * an explicit boolean maintained transactionally on create/delete.
	 *
	 * @return HasOne<Track,$this>
	 */
	public function primaryTrack(): HasOne
	{
		return $this->hasOne(Track::class, 'album_id', 'id')->where('is_primary', true);
	}

	/**
	 * Return the License used by the album.
	 *
	 * @throws ConfigurationKeyMissingException
	 */
	protected function getLicenseAttribute(string|LicenseType|null $value): LicenseType
	{
		$config_manager = app(ConfigManager::class);
		if ($value === null || $value === 'none' || $value === LicenseType::NONE) {
			return $config_manager->getValueAsEnum('default_license', LicenseType::class);
		}

		if (is_string($value)) {
			return LicenseType::from($value);
		}

		return $value;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @throws ModelDBException
	 * @throws MediaFileOperationException
	 */
	public function performDeleteOnModel(): void
	{
		new Delete()->do([$this->id]);
		$this->exists = false;
	}

	/**
	 * This method is a no-op.
	 *
	 * This method is originally defined by {@link NodeTrait::deleteDescendants()}
	 * and called as part of the event listener for the 'deleting' event.
	 * The event listener is installed by {@link NodeTrait::bootNodeTrait()}.
	 *
	 * For efficiency reasons all descendants are deleted by
	 * {@link Delete::do()}.
	 * Hence, we must avoid any attempt to delete the descendants twice.
	 *
	 * @codeCoverageIgnore
	 */
	protected function deleteDescendants(): void
	{
		// deliberately a no op
	}

	/**
	 * Sets the ownership of all child albums and child photos to the owner
	 * of this album.
	 *
	 * ANSI SQL does not allow a `JOIN`-clause in the table reference
	 * of `UPDATE` statements.
	 * MySQL and PostgreSQL have their proprietary but different
	 * extension for that, SQLite does not support it at all.
	 * Hence, we must use a (slightly) less efficient, but
	 * SQL-compatible `WHERE EXIST` condition instead of a `JOIN`.
	 * This also means that we cannot use the succinct statements
	 *
	 *     $this->descendants()->update(['owner_id' => $this->owner_id])
	 *     $this->all_photos()->update(['owner_id' => $this->owner_id])
	 *
	 * because these method return queries which use `JOINS`.
	 * So, we need to build the queries from scratch.
	 */
	public function fixOwnershipOfChildren(): void
	{
		$this->refreshNode();
		$lft = $this->_lft;
		$rgt = $this->_rgt;

		BaseAlbumImpl::query()
			->whereExists(function (BaseBuilder $q) use ($lft, $rgt): void {
				$q
					->from('albums')
					->whereColumn('base_albums.id', '=', 'albums.id')
					->whereBetween('albums._lft', [$lft + 1, $rgt - 1]);
			})
			->update(['owner_id' => $this->owner_id]);
	}

	/**
	 * Create a new Eloquent query builder for the model.
	 *
	 * @param BaseBuilder $query
	 *
	 * @return AlbumBuilder<Album>
	 */
	public function newEloquentBuilder($query): AlbumBuilder
	{
		return new AlbumBuilder($query);
	}

	/**
	 * Defines accessor for the Aspect Ratio.
	 */
	protected function getAlbumThumbAspectRatioAttribute(): ?AspectRatioType
	{
		return AspectRatioType::tryFrom($this->attributes['album_thumb_aspect_ratio'] ?? '');
	}

	/**
	 * Defines setter for Aspect Ratio.
	 */
	protected function setAlbumThumbAspectRatioAttribute(?AspectRatioType $aspect_ratio): void
	{
		$this->attributes['album_thumb_aspect_ratio'] = $aspect_ratio?->value;
	}

	/**
	 * Defines accessor for the Album Timeline.
	 */
	protected function getAlbumTimelineAttribute(): ?TimelineAlbumGranularity
	{
		return TimelineAlbumGranularity::tryFrom($this->attributes['album_timeline'] ?? '');
	}

	/**
	 * Defines setter for Album Timeline.
	 */
	protected function setAlbumTimelineAttribute(?TimelineAlbumGranularity $album_timeline): void
	{
		$this->attributes['album_timeline'] = $album_timeline?->value;
	}

	/**
	 * Get the color palette from the album's header photo.
	 */
	public function getHeaderPalette(): ?Palette
	{
		return $this->header?->palette;
	}

	/**
	 * Get the computed title color as hex string based on title_color setting.
	 * Returns white/black hex or palette color if available.
	 */
	public function getComputedTitleColor(): string
	{
		return match ($this->title_color) {
			AlbumTitleColor::WHITE => '#ffffff',
			AlbumTitleColor::BLACK => '#000000',
			default => $this->getPaletteColor(),
		};
	}

	/**
	 * Return the title color for the current album palette.
	 *
	 * @return string
	 */
	private function getPaletteColor(): string
	{
		// Handle palette colors (color1 through color5)
		$palette = $this->getHeaderPalette();
		if ($palette === null) {
			return '#ffffff';
		}

		return match ($this->title_color) {
			AlbumTitleColor::COLOUR_1 => Palette::toHex($palette->colour_1),
			AlbumTitleColor::COLOUR_2 => Palette::toHex($palette->colour_2),
			AlbumTitleColor::COLOUR_3 => Palette::toHex($palette->colour_3),
			AlbumTitleColor::COLOUR_4 => Palette::toHex($palette->colour_4),
			AlbumTitleColor::COLOUR_5 => Palette::toHex($palette->colour_5),
			default => '#ffffff',
		};
	}

	/**
	 * Accessor for the "virtual" attribute {@link Album::$track_url}.
	 *
	 * Back-compat accessor for v7 (FR-055-09): resolves to the primary track's URL.
	 *
	 * @return string|null the url of the primary track
	 */
	public function getTrackUrlAttribute(): ?string
	{
		return $this->primaryTrack?->url;
	}

	/**
	 * Set the GPX track for the album (legacy v7 single-track upload, FR-055-04).
	 *
	 * Delegates to the primary {@link Track}: updates it in place if one
	 * exists, otherwise creates the album's first (and thus primary) track.
	 *
	 * @param UploadedFile $file the GPX track file to be set
	 *
	 * @throws ModelDBException
	 * @throws MediaFileOperationException
	 *
	 * @codeCoverageIgnore tested Locally
	 */
	public function setTrack(UploadedFile $file): void
	{
		try {
			$name = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
			$primary = $this->primaryTrack()->first();

			if ($primary !== null) {
				Storage::disk($primary->disk->value)->delete($primary->file_name);
				$primary->file_name = $this->storeTrackFile($file);
				$primary->name = $name;
				$primary->disk = StorageDiskType::LOCAL;
				$primary->save();
				$track = $primary;
			} else {
				$track = new Track();
				$track->album_id = $this->id;
				$track->name = $name;
				$track->file_name = $this->storeTrackFile($file);
				$track->is_primary = true;
				$track->save();
			}

			if (Features::active('use-s3')) {
				UploadTrackToS3Job::dispatch($track, $this->owner_id);
			}
		} catch (ModelDBException $e) {
			throw $e;
		} catch (\Exception $e) {
			throw new MediaFileOperationException('Could not save track file', $e);
		}
	}

	/**
	 * Stores the uploaded track file on the local disk and returns its storage-relative path.
	 *
	 * @throws \Exception
	 */
	private function storeTrackFile(UploadedFile $file): string
	{
		$new_track_name = strtr(base64_encode(random_bytes(18)), '+/', '-_') . '.xml';
		Storage::disk(StorageDiskType::LOCAL->value)->putFileAs('tracks/', $file, $new_track_name);

		return 'tracks/' . $new_track_name;
	}

	/**
	 * Delete the primary track of the album (legacy v7 single-track delete, FR-055-05).
	 *
	 * If another track remains, the next-oldest one is promoted to primary
	 * (Q-055-10 — not automatic, no `ofMany` relation resolves this).
	 *
	 * @throws ModelDBException
	 *
	 * @codeCoverageIgnore tested Locally
	 */
	public function deleteTrack(): void
	{
		DB::transaction(function (): void {
			$primary = $this->primaryTrack()->first();
			if ($primary === null) {
				return;
			}

			Storage::disk($primary->disk->value)->delete($primary->file_name);
			$primary->delete();

			$next = $this->tracks()->first();
			if ($next !== null) {
				$next->is_primary = true;
				$next->save();
			}
		});
	}

	protected function getAlbumSortingAttribute(): ?AlbumSortingCriterion
	{
		$sorting_column = $this->attributes['album_sorting_col'];
		$sorting_order = $this->attributes['album_sorting_order'];

		return ($sorting_column === null || $sorting_order === null) ?
			null :
			new AlbumSortingCriterion(
				ColumnSortingType::from($sorting_column),
				OrderSortingType::from($sorting_order));
	}

	protected function setAlbumSortingAttribute(?AlbumSortingCriterion $sorting): void
	{
		$this->attributes['album_sorting_col'] = $sorting?->column->value;
		$this->attributes['album_sorting_order'] = $sorting?->order->value;
	}

	/**
	 * Returns the criterion acc. to which **albums** inside the album shall be sorted.
	 */
	public function getEffectiveAlbumSorting(): AlbumSortingCriterion
	{
		return $this->getAlbumSortingAttribute() ?? AlbumSortingCriterion::createDefault();
	}

	/**
	 * Get the purchasable settings for this album.
	 *
	 * @return \Illuminate\Database\Eloquent\Relations\HasOne<Purchasable,$this>
	 */
	public function purchasable()
	{
		return $this->hasOne(Purchasable::class)->whereNull('photo_id');
	}

	/**
	 * Check if an album is purchasable (as a collection).
	 *
	 * @return bool Whether the album is actively purchasable
	 */
	public function isPurchasable(): bool
	{
		return $this->purchasable?->is_active === true;
	}

	/**
	 * Get all active purchasable prices for this album (as a collection).
	 *
	 * @return HasManyThrough<PurchasablePrice,Purchasable,$this>
	 */
	public function prices(): HasManyThrough
	{
		return $this->hasManyThrough(PurchasablePrice::class, Purchasable::class)
			->where('purchasables.is_active', true)
			->whereNull('purchasables.photo_id');
	}

	/**
	 * The album's hide-rejected setting, or the instance default when unset
	 * (Feature 129, FR-129-18). The edition is not checked here: without Pro
	 * nothing is hidden whatever this returns (FR-129-15).
	 */
	public function getEffectiveRejectedPhotosVisibility(): RejectedPhotosVisibility
	{
		return $this->rejected_photos_visibility ??
			app(ConfigManager::class)->getValueAsEnum('rejected_photos_visibility', RejectedPhotosVisibility::class) ??
			RejectedPhotosVisibility::SHOWN;
	}
}
