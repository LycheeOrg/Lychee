<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers\AiVision;

use App\Exceptions\AiVision\DifferentPersonAlreadyClaimedException;
use App\Exceptions\AiVision\NoMatchingPersonException;
use App\Exceptions\AiVision\PersonAlreadyClaimedException;
use App\Exceptions\ExternalComponentFailedException;
use App\Exceptions\UnauthorizedException;
use App\Http\Requests\Person\SelfieClaimRequest;
use App\Http\Resources\Models\PersonResource;
use App\Models\Face;
use App\Models\Person;
use App\Models\User;
use App\Repositories\ConfigManager;
use App\Services\Image\FacialRecognitionService;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use function Safe\unlink;

/**
 * Controller for selfie-based Person claim.
 * Forwards the selfie image to the Python service /match endpoint,
 * then links the matched Person to the authenticated user.
 */
class SelfieClaimController extends Controller
{
	/**
	 * Upload a selfie to find and claim the matching Person.
	 *
	 * POST /Person/claim-by-selfie
	 *
	 * @return PersonResource
	 *
	 * @throws ExternalComponentFailedException
	 * @throws NoMatchingPersonException
	 * @throws PersonAlreadyClaimedException
	 * @throws DifferentPersonAlreadyClaimedException
	 * @throws UnauthorizedException
	 */
	public function claimBySelfie(SelfieClaimRequest $request, ConfigManager $config_manager, FacialRecognitionService $facial_recognition_service): PersonResource
	{
		/** @var \App\Models\User $user */
		$user = Auth::user();

		if (!$facial_recognition_service->isConfigured()) {
			throw new ExternalComponentFailedException('AI Vision service is not configured.');
		}

		$selfie = $request->selfie;

		try {
			$data = $facial_recognition_service->matchSelfie($selfie->getRealPath(), $selfie->getClientOriginalName());
		} catch (\Exception $e) {
			throw new ExternalComponentFailedException('AI Vision service is unavailable.', $e);
		} finally {
			// Discard selfie immediately
			unlink($selfie->getRealPath());
		}

		if ($data === null) {
			throw new ExternalComponentFailedException('AI Vision service returned an error.');
		}

		/** @var array{matches: array<array{lychee_face_id: string, confidence: float}>} $data */
		$matches = $data['matches'] ?? [];

		if ($matches === []) {
			throw new NoMatchingPersonException();
		}

		$threshold = (float) $config_manager->getValueAsString('ai_vision_face_selfie_confidence_threshold');
		$best_match = $matches[0];

		if ($best_match['confidence'] < $threshold) {
			throw new NoMatchingPersonException('No matching person found with sufficient confidence.');
		}

		$face = Face::findOrFail($best_match['lychee_face_id']);

		if ($face->person_id === null) {
			throw new NoMatchingPersonException('No person associated with the matched face.');
		}

		$person_id = $face->person_id;

		// Check if user claims are allowed
		if (!$user->may_administrate && !$config_manager->getValueAsBool('ai_vision_face_allow_user_claim')) {
			throw new UnauthorizedException('User claims are not permitted by the administrator.');
		}

		$person = DB::transaction(function () use ($person_id, $user): Person {
			// Lock the user row (serializes concurrent claims by the same user)
			// and the Person row (serializes concurrent claims of the same Person),
			// so the checks below and the save are atomic.
			// On SQLite lockForUpdate() is a no-op: the IMMEDIATE transaction mode (config/database.php)
			// takes the write lock before these reads instead.
			User::query()->where('id', '=', $user->id)->lockForUpdate()->firstOrFail();
			$person = Person::query()->where('id', '=', $person_id)->lockForUpdate()->firstOrFail();

			// Check if already claimed by another user
			if ($person->user_id !== null && $person->user_id !== $user->id) {
				throw new PersonAlreadyClaimedException();
			}

			// Ensure user doesn't already have a different person linked
			$existing = Person::where('user_id', '=', $user->id)->where('id', '!=', $person->id)->first();
			if ($existing !== null) {
				throw new DifferentPersonAlreadyClaimedException();
			}

			$person->user_id = $user->id;
			$person->save();

			return $person;
		});

		return PersonResource::fromModel($person->fresh());
	}
}
