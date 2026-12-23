<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Resources\C2pa;

use App\Enum\C2paState;
use App\Enum\C2paTrustList;
use App\Metadata\C2pa\C2paReport;
use App\Models\PhotoC2pa;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The Content Credentials of a photo as v8 shows them (Feature 138,
 * DO-138-04): the stored verdict, and a summary of the manifest built from
 * the stored report (D7). The report itself stays on the server.
 *
 * Every text here comes from the file (NFR-138-07): it is plain text, cut
 * by {@see C2paReport}, and must be shown as such.
 */
#[TypeScript()]
class C2paResource extends Data
{
	/**
	 * @param C2paState          $state             what the validation found
	 * @param C2paTrustList|null $trust_list        the list the signer chains to, for a trusted manifest
	 * @param bool               $is_upload_check   the file was checked as uploaded (else later, as stored)
	 * @param bool               $is_file_modified  Lychee rewrote the checked file since
	 * @param string             $checked_at        when it was checked, ISO 8601
	 * @param string|null        $signer            common name of the signing certificate
	 * @param string|null        $issuer            who issued that certificate
	 * @param string|null        $signed_at         signing time, ISO 8601
	 * @param string|null        $generator         the camera or software that made the manifest
	 * @param string|null        $source_type       IPTC digital source type, e.g. `digitalCapture`
	 * @param bool               $is_ai_generated   the source type names a generative model
	 * @param string[]           $actions           action labels, e.g. `c2pa.created`
	 * @param int                $ingredients_count how many files this one was made from
	 * @param string[]           $failure_codes     validation status codes reported as failures
	 */
	public function __construct(
		public C2paState $state,
		public ?C2paTrustList $trust_list,
		public bool $is_upload_check,
		public bool $is_file_modified,
		public string $checked_at,
		public ?string $signer,
		public ?string $issuer,
		public ?string $signed_at,
		public ?string $generator,
		public ?string $source_type,
		public bool $is_ai_generated,
		#[LiteralTypeScriptType('string[]')]
		public array $actions,
		public int $ingredients_count,
		#[LiteralTypeScriptType('string[]')]
		public array $failure_codes,
	) {
	}

	/**
	 * `null` for a photo that was not checked, or could not be (FR-138-11).
	 */
	public static function fromModel(?PhotoC2pa $row): ?self
	{
		if ($row === null || $row->state === null) {
			return null;
		}

		$report = C2paReport::fromArray($row->report);

		return new self(
			state: $row->state,
			trust_list: $row->trust_list,
			is_upload_check: $row->is_upload_check,
			is_file_modified: $row->is_file_modified,
			checked_at: $row->updated_at->toIso8601String(),
			signer: $report->signer,
			issuer: $report->issuer,
			signed_at: $report->signed_at,
			generator: $report->generator,
			source_type: $report->source_type,
			is_ai_generated: $report->is_ai_generated,
			actions: $report->actions,
			ingredients_count: $report->ingredients_count,
			failure_codes: $report->failure_codes,
		);
	}
}
