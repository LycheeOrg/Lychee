<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

/**
 * We don't care for unhandled exceptions in tests.
 * It is the nature of a test to throw an exception.
 * Without this suppression we had 100+ Linter warning in this file which
 * don't help anything.
 *
 * @noinspection PhpDocMissingThrowsInspection
 * @noinspection PhpUnhandledExceptionInspection
 */

namespace Tests\Unit\Models;

use App\Contracts\Models\AbstractAlbum;
use App\Enum\SmartAlbumType;
use App\Exceptions\Internal\FailedModelAssumptionException;
use App\Models\Album;
use App\Models\Extensions\Thumb;
use App\Models\Face;
use App\Models\Person;
use App\Models\PersonAlbum;
use App\Models\Photo;
use App\Models\TagAlbum;
use App\Models\User;
use App\SmartAlbums\UnsortedAlbum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\AbstractTestCase;

/**
 * Feature 123 (ADR-123-01, Q-123-02 A): `AbstractAlbum` exposes `id`, `title`
 * and `thumb` as interface properties. Eloquent albums satisfy them with
 * virtual hooks over `getAttribute()`/`setAttribute()`, smart albums with
 * `protected(set)` properties and a cached `thumb` hook.
 */
class AbstractAlbumPropertiesTest extends AbstractTestCase
{
	use DatabaseTransactions;

	/**
	 * FR-123-07: the contract declares get-only properties instead of the `get_id()`, `get_title()` and `get_thumb()` getters.
	 */
	public function testContractDeclaresIdTitleAndThumbProperties(): void
	{
		$contract = new \ReflectionClass(AbstractAlbum::class);

		$expected_types = ['id' => 'string', 'title' => 'string', 'thumb' => '?' . Thumb::class];
		foreach ($expected_types as $name => $type) {
			self::assertTrue($contract->hasProperty($name), 'AbstractAlbum does not declare $' . $name);
			$property = $contract->getProperty($name);
			self::assertSame($type, (string) $property->getType(), '$' . $name);
			self::assertTrue($property->hasHook(\PropertyHookType::Get), '$' . $name . ' has no get hook');
			self::assertFalse($property->hasHook(\PropertyHookType::Set), '$' . $name . ' is writable through the contract');
		}

		foreach (['get_id', 'get_title', 'get_thumb'] as $getter) {
			self::assertFalse($contract->hasMethod($getter), 'AbstractAlbum still declares ' . $getter . '()');
		}
		// get_photos() is behaviour (smart albums paginate), not a plain getter: it stays (Q-123-06).
		self::assertTrue($contract->hasMethod('get_photos'), 'AbstractAlbum no longer declares get_photos()');
	}

	/**
	 * S-123-09 on an Eloquent album: the thumb comes from the eagerly loaded `thumb` relation.
	 */
	public function testAlbumExposesIdTitleAndThumb(): void
	{
		$user = User::factory()->create();
		$album = Album::factory()->as_root()->owned_by($user)->with_title('Holidays')->create();
		$photo = Photo::factory()->owned_by($user)->in($album)->create();
		// The automatic covers are computed by a job; an explicit cover is resolved on load.
		$album->cover_id = $photo->id;
		$album->save();
		$this->actingAs($user);

		$loaded = Album::query()->findOrFail($album->id);

		self::assertSame([$album->id, 'Holidays', $photo->id], $this->readThroughContract($loaded));
	}

	/**
	 * S-123-09 on a tag album: the thumb comes from the `getThumbAttribute()` accessor.
	 */
	public function testTagAlbumExposesIdTitleAndThumb(): void
	{
		$user = User::factory()->create();
		$cover = Photo::factory()->owned_by($user)->create();
		$tag_album = TagAlbum::factory()->owned_by($user)->create(['title' => 'Sunsets', 'cover_id' => $cover->id]);

		self::assertSame([$tag_album->id, 'Sunsets', $cover->id], $this->readThroughContract($tag_album));
	}

	/**
	 * S-123-09 on a person album: the thumb comes from the `getThumbAttribute()` accessor.
	 */
	public function testPersonAlbumExposesIdTitleAndThumb(): void
	{
		$user = User::factory()->create();
		$person = Person::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create();
		Face::factory()->for_photo($photo)->for_person($person)->create();

		// No PersonAlbumFactory exists; build it like App\Actions\Album\CreatePersonAlbum does.
		$person_album = new PersonAlbum();
		$person_album->title = 'Alice';
		$person_album->owner_id = $user->id;
		$person_album->is_and = false;
		$person_album->save();
		$person_album->persons()->attach($person->id);

		// An unsorted photo is only visible to its owner.
		$this->actingAs($user);

		self::assertSame([$person_album->id, 'Alice', $photo->id], $this->readThroughContract($person_album));
	}

	/**
	 * S-123-09 on a smart album: `id` and `title` are set by the constructor,
	 * `thumb` is computed on first read.
	 */
	public function testSmartAlbumExposesIdTitleAndThumb(): void
	{
		$user = User::factory()->create();
		$photo = Photo::factory()->owned_by($user)->create();
		$this->actingAs($user);

		self::assertSame(
			[SmartAlbumType::UNSORTED->value, __('gallery.smart_album.unsorted'), $photo->id],
			$this->readThroughContract(UnsortedAlbum::getInstance())
		);
	}

	/**
	 * S-123-10 (FR-123-11, Q-123-06): an album that is not saved yet reads
	 * `''` for its unset `id` and `title`, also through `isset()` and `??`,
	 * because Laravel reads them itself on such albums. A saved album without
	 * them is a broken invariant and throws.
	 */
	public function testUnsavedAlbumReadsEmptyIdAndTitle(): void
	{
		$album = new Album();

		self::assertSame(['', ''], [$album->id, $album->title]);
		self::assertTrue(isset($album->id));
		self::assertSame('', $album->title ?? 'fallback');
		self::assertNull($album->getAttributes()['id'] ?? null, 'The read must not write the attribute.');

		$album->exists = true;
		$this->expectException(FailedModelAssumptionException::class);
		$album->id;
	}

	/**
	 * S-123-11: the hooks go through `getAttribute()` and `setAttribute()`, so
	 * Eloquent's own machinery sees the same attributes as before.
	 */
	public function testEloquentBehaviourIsUnchanged(): void
	{
		$user = User::factory()->create();
		$created = Album::factory()->as_root()->owned_by($user)->with_title('Before')->create();

		// newFromBuilder()
		$album = Album::query()->findOrFail($created->id);
		self::assertSame($created->id, $album->getKey());

		// fill() and a direct write both land in the parent implementation, which holds the title.
		Model::unguarded(fn () => $album->fill(['title' => 'Filled']));
		self::assertSame('Filled', $album->title);
		$album->title = 'Written';
		self::assertSame('Written', $album->base_class->getAttribute('title'));
		self::assertSame(['title' => 'Written'], $album->base_class->getDirty());
		self::assertTrue($album->isDirty());

		// ArrayAccess and the raw attribute store. toArray() is disabled on albums by design,
		// and attributesToArray() already fails on Album (the `album_thumb_aspect_ratio` enum cast).
		self::assertSame('Written', $album['title']);
		self::assertSame($album->id, $album['id']);
		self::assertSame($album->id, $album->getAttributes()['id']);

		// The write is persisted.
		$album->save();
		self::assertSame('Written', Album::query()->findOrFail($album->id)->title);

		// replicate() is not covered: it fails on Album for the same enum cast, and no code replicates albums.

		// serialize() round-trip.
		$restored = unserialize(serialize($album));
		self::assertSame([$album->id, 'Written'], [$restored->id, $restored->title]);
	}

	/**
	 * S-123-11: `serialize()` never runs the `id` and `title` hooks, so it also
	 * works on an album where they are not set: a fresh album, and the blank
	 * album a `BelongsToMany` pivot keeps as `pivotRelated` (a photo with its
	 * albums loaded, as the shared test fixtures snapshot them).
	 */
	public function testSerializeDoesNotRunTheHooks(): void
	{
		$fresh = unserialize(serialize(new Album()));
		self::assertInstanceOf(Album::class, $fresh);
		self::assertNull($fresh->getAttributes()['id'] ?? null);

		$user = User::factory()->create();
		$album = Album::factory()->as_root()->owned_by($user)->with_title('Pivot')->create();
		$photo = Photo::factory()->owned_by($user)->in($album)->create();
		$loaded = Photo::query()->with('albums')->findOrFail($photo->id);

		/** @var Photo $restored */
		$restored = unserialize(serialize($loaded));
		$restored_album = $restored->albums->first();
		self::assertInstanceOf(Album::class, $restored_album);
		self::assertSame([$album->id, 'Pivot'], [$restored_album->id, $restored_album->title]);
	}

	/**
	 * Reads the three properties through the contract type, as consumers of `AbstractAlbum` do.
	 *
	 * @return array{0:string,1:string,2:string|null}
	 */
	private function readThroughContract(AbstractAlbum $album): array
	{
		return [$album->id, $album->title, $album->thumb?->id];
	}
}
