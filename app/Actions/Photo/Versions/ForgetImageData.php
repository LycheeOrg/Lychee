<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Photo\Versions;

use App\Actions\Shared\DispatchAfterDelete;
use App\Assets\DbBool;
use App\Jobs\DeleteFaceEmbeddingsJob;
use App\Jobs\RecomputePersonStatsJob;
use App\Models\Photo;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Feature 134 (FR-134-12, Q-134-04): what was read from the previous image
 * no longer describes the photo once another version is current.
 *
 * Its faces go as on photo delete (crop files, embeddings, the statistics of
 * their persons), with its NSFW findings and its colour palette; the scans
 * and the palette extraction run again on the current image afterwards.
 */
class ForgetImageData
{
	/**
	 * @return array<int,string> the persons the deleted faces showed: the photo left their person albums
	 */
	public function do(Photo $photo): array
	{
		/** @var Collection<int,object{id:string,person_id:int|string|null,is_dismissed:bool|int|string,crop_token:string|null}> $faces */
		$faces = DB::table('faces')->where('photo_id', '=', $photo->id)->get(['id', 'person_id', 'is_dismissed', 'crop_token']);
		$face_ids = $faces->pluck('id')->values()->all();
		$person_ids = $faces
			->filter(fn (object $face): bool => $face->person_id !== null && !DbBool::parse($face->is_dismissed))
			->pluck('person_id')
			->unique()
			->values()
			->all();

		DB::transaction(function () use ($photo, $face_ids): void {
			if ($face_ids !== []) {
				DB::table('persons')->whereIn('representative_face_id', $face_ids)->update(['representative_face_id' => null]);
				DB::table('face_suggestions')->where(fn (Builder $q) => $q->whereIn('face_id', $face_ids)->orWhereIn('suggested_face_id', $face_ids))->delete();
				DB::table('faces')->whereIn('id', $face_ids)->delete();
			}
			DB::table('nsfw_detections')->where('photo_id', '=', $photo->id)->delete();
			DB::table('palettes')->where('photo_id', '=', $photo->id)->delete();
		});
		$photo->unsetRelation('palette');
		$photo->unsetRelation('faces');

		$faces->pluck('crop_token')->filter()->each(fn (string $token): bool => Storage::disk('images')->delete(self::cropPath($token)));

		$jobs = [];
		if ($person_ids !== []) {
			$jobs[] = new RecomputePersonStatsJob($person_ids);
		}
		if ($face_ids !== []) {
			$jobs[] = new DeleteFaceEmbeddingsJob($face_ids);
		}
		DispatchAfterDelete::dispatch($jobs);

		return array_map(strval(...), $person_ids);
	}

	private static function cropPath(string $token): string
	{
		return 'faces/' . substr($token, 0, 2) . '/' . substr($token, 2, 2) . '/' . $token . '.jpg';
	}
}
