<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers\AiVision;

use App\Exceptions\AiVision\ClusterNotFoundException;
use App\Factories\PersonFactory;
use App\Http\Requests\Face\ClusterAssignRequest;
use App\Http\Requests\Face\ClusterDismissRequest;
use App\Http\Requests\Face\ClusterFacesRequest;
use App\Http\Requests\Face\ClusterIndexRequest;
use App\Http\Requests\Face\UnclusterFacesRequest;
use App\Http\Resources\Collections\PaginatedClustersResource;
use App\Http\Resources\Collections\PaginatedFaceResource;
use App\Http\Resources\Models\ClusterPreviewResource;
use App\Models\Face;
use App\Models\Photo;
use App\Policies\AlbumPolicy;
use App\Policies\PhotoQueryPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

class FaceClusterController extends Controller
{
	private const int PER_PAGE = 20;
	private const int SAMPLE_SIZE = 5;

	public function __construct(
		protected PhotoQueryPolicy $photo_query_policy,
	) {
	}

	/**
	 * Restricts a face query to faces of photos which are accessible to the current user.
	 *
	 * @template TModel of Face
	 *
	 * @param Builder<TModel> $query
	 *
	 * @return Builder<TModel>
	 */
	private function applyAccessibilityFilter(Builder $query): Builder
	{
		$user = Auth::user();
		$unlocked_album_ids = AlbumPolicy::getUnlockedAlbumIDs();

		$accessible_photo_ids = $this->photo_query_policy->applySearchabilityFilter(
			query: Photo::query()->select('photos.id'),
			user: $user,
			unlocked_album_ids: $unlocked_album_ids,
		);

		return $query->whereIn('photo_id', $accessible_photo_ids);
	}

	public function index(ClusterIndexRequest $request): PaginatedClustersResource
	{
		$page = (int) $request->query('page', '1');
		$totals = $this->applyAccessibilityFilter(Face::query())
			->whereNotNull('cluster_label')
			->where('cluster_label', '>', -1)
			->whereNull('person_id')
			->notDismissed()
			->selectRaw('cluster_label, COUNT(*) as face_count')
			->groupBy('cluster_label')
			->orderBy('face_count', 'desc')
			// Tie-breaker: without it equal-sized clusters come back in any order and pages overlap.
			->orderBy('cluster_label')
			->get();
		$total = $totals->count();
		$paginated = $totals->forPage($page, self::PER_PAGE)->values();

		// Prefetch sample faces for all clusters in the paginated set to avoid N+1
		$cluster_labels = $paginated->pluck('cluster_label')->all();
		$samples_by_cluster = $this->applyAccessibilityFilter(Face::query())
			->whereIn('cluster_label', $cluster_labels)
			->whereNull('person_id')
			->notDismissed()
			->whereNotNull('crop_token')
			->select('cluster_label', 'crop_token', 'confidence')
			->orderBy('cluster_label')
			->orderByDesc('confidence')
			->get()
			->groupBy('cluster_label')
			->map(fn ($faces) => $faces->take(self::SAMPLE_SIZE)->pluck('crop_token')->map(
				static fn ($tok): string => 'uploads/faces/' . substr($tok, 0, 2) . '/' . substr($tok, 2, 2) . '/' . $tok . '.jpg'
			)->all());

		$items = $paginated->map(function (Face $row) use ($samples_by_cluster): ClusterPreviewResource {
			$cluster_label = (int) $row->cluster_label;
			$face_count = (int) $row->face_count; // @phpstan-ignore property.notFound (see line 34)
			$samples = $samples_by_cluster->get($cluster_label, []);

			return new ClusterPreviewResource($cluster_label, $face_count, $samples);
		});

		$paginator = new LengthAwarePaginator($items, $total, self::PER_PAGE, $page, ['path' => $request->url()]);

		return new PaginatedClustersResource($paginator);
	}

	/**
	 * @return array{assigned_count:int}
	 */
	public function assign(ClusterAssignRequest $request, int $label, PersonFactory $person_factory): array
	{
		$person = $person_factory->findOrCreate($request->person_id, $request->new_person_name);
		$count = $this->applyAccessibilityFilter(Face::where('cluster_label', '=', $label))
			->whereNull('person_id')
			->notDismissed()
			->update(['person_id' => $person->id]);

		// Recount denormalized counters after the bulk update.
		$person->face_count = Face::where('person_id', '=', $person->id)->where('is_dismissed', '=', false)->count();
		$person->photo_count = Face::where('person_id', '=', $person->id)->where('is_dismissed', '=', false)->distinct('photo_id')->count('photo_id');
		$person->save();

		return ['assigned_count' => $count];
	}

	/**
	 * @return array{dismissed_count:int}
	 */
	public function dismiss(ClusterDismissRequest $request, int $label): array
	{
		$count = $this->applyAccessibilityFilter(Face::where('cluster_label', '=', $label))
			->whereNull('person_id')
			->notDismissed()
			->update(['is_dismissed' => true]);

		return ['dismissed_count' => $count];
	}

	/**
	 * Remove selected faces from a cluster by setting cluster_label = NULL.
	 * Only affects qualifying faces (cluster_label = label, person_id IS NULL, is_dismissed = false).
	 *
	 * POST /FaceDetection/clusters/{label}/uncluster
	 *
	 * @return array{unclustered_count: int}
	 */
	public function uncluster(UnclusterFacesRequest $request, int $label): array
	{
		$count = $this->applyAccessibilityFilter(Face::whereIn('id', $request->face_ids))
			->where('cluster_label', '=', $label)
			->whereNull('person_id')
			->notDismissed()
			->update(['cluster_label' => null]);

		return ['unclustered_count' => $count];
	}

	/**
	 * List the faces belonging to a cluster (unassigned, not dismissed).
	 *
	 * GET /FaceDetection/clusters/{label}/faces
	 */
	public function faces(ClusterFacesRequest $request, int $label): PaginatedFaceResource
	{
		$exists = $this->applyAccessibilityFilter(Face::query())
			->where('cluster_label', '=', $label)
			->whereNull('person_id')
			->notDismissed()
			->exists();

		if (!$exists) {
			throw new ClusterNotFoundException();
		}

		$paginated = $this->applyAccessibilityFilter(Face::query())
			->where('cluster_label', '=', $label)
			->whereNull('person_id')
			->notDismissed()
			->with(['person', 'suggestions.suggestedFace.person'])
			->orderByDesc('confidence')
			->paginate(50);

		return new PaginatedFaceResource($paginated);
	}
}
