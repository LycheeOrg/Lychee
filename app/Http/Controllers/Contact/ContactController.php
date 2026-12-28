<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers\Contact;

use App\Actions\Search\Strategies\Traits\EscapesLikeWildcards;
use App\Exceptions\ConsentRequiredException;
use App\Exceptions\IncorrectSecurityAnswerException;
use App\Http\Requests\Contact\ContactMessagesListRequest;
use App\Http\Requests\Contact\DeleteContactMessageRequest;
use App\Http\Requests\Contact\StoreContactMessageRequest;
use App\Http\Requests\Contact\UpdateContactMessageRequest;
use App\Http\Resources\Collections\ContactMessageCollectionResource;
use App\Http\Resources\GalleryConfigs\ContactConfig;
use App\Http\Resources\Models\ContactMessageResource;
use App\Http\Resources\Models\ContactMessageSubmitResource;
use App\Models\ContactMessage;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class ContactController extends Controller
{
	use EscapesLikeWildcards;

	/**
	 * Return the contact form configuration values.
	 */
	public function init(): ContactConfig
	{
		return new ContactConfig();
	}

	/**
	 * Store a new contact message from a public visitor.
	 *
	 * @throws IncorrectSecurityAnswerException
	 * @throws ConsentRequiredException
	 */
	public function store(StoreContactMessageRequest $request): ContactMessageSubmitResource
	{
		// Validate security answer if configured
		$security_question = $request->configs()->getValueAsString('contact_form_security_question');
		$security_answer = $request->configs()->getValueAsString('contact_form_security_answer');
		if ($security_question !== '' && $security_answer !== '') {
			if (strcasecmp(trim($request->security_answer), trim($security_answer)) !== 0) {
				throw new IncorrectSecurityAnswerException();
			}
		}

		// Validate consent if configured
		$is_consent_required = $request->configs()->getValueAsBool('contact_form_custom_consent_required');
		if ($is_consent_required && !$request->consent_agreed) {
			throw new ConsentRequiredException();
		}

		ContactMessage::create([
			'name' => $request->name,
			'email' => $request->email,
			'message' => $request->message_body,
			'ip_address' => $request->ip(),
			'user_agent' => $request->userAgent(),
		]);

		return new ContactMessageSubmitResource(success: true, message: 'Thank you for your message. We will get back to you soon.');
	}

	/**
	 * List all contact messages (admin only).
	 */
	public function index(ContactMessagesListRequest $request): ContactMessageCollectionResource
	{
		$per_page = min((int) $request->query('per_page', 20), 100);
		$page = max((int) $request->query('page', 1), 1);
		$search = $request->query('search', '');
		$is_read_filter = $request->query('is_read');

		$query = ContactMessage::query()->orderBy('created_at', 'desc');

		if (is_string($search) && $search !== '') {
			$pattern = '%' . $this->escapeLike($search) . '%';
			// LIKE ignores case on MySQL and SQLite, but not on PostgreSQL.
			$like = (DB::getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE') . " ? ESCAPE '!'";
			$query->where(function ($q) use ($pattern, $like): void {
				$q->whereRaw('name ' . $like, [$pattern])
					->orWhereRaw('email ' . $like, [$pattern])
					->orWhereRaw('message ' . $like, [$pattern]);
			});
		}

		if ($is_read_filter !== null) {
			$query->where('is_read', filter_var($is_read_filter, FILTER_VALIDATE_BOOLEAN));
		}

		$total = $query->count();
		$messages = $query->offset(($page - 1) * $per_page)->limit($per_page)->get();

		return new ContactMessageCollectionResource(
			$messages->map(fn (ContactMessage $m): ContactMessageResource => new ContactMessageResource($m)),
			$total,
			$per_page,
			$page,
		);
	}

	/**
	 * Update a contact message (mark as read/unread).
	 */
	public function update(UpdateContactMessageRequest $request): ContactMessageResource
	{
		$message = $request->contact_message;
		$message->is_read = $request->is_read;
		$message->save();

		return new ContactMessageResource($message);
	}

	/**
	 * Delete a contact message.
	 */
	public function destroy(DeleteContactMessageRequest $request): Response
	{
		$request->contact_message->delete();

		return response()->noContent();
	}
}
