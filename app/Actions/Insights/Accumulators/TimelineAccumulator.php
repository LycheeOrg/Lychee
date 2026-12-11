<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Insights\Accumulators;

use App\Actions\Insights\Helpers\DatedItem;
use App\Actions\Insights\Helpers\DeviceSpan;
use App\Actions\Insights\Helpers\LocalMoment;
use App\Actions\Insights\Helpers\TimelineRecord;
use App\Actions\Insights\PhotoRow;
use App\Enum\TimelineEventKind;
use App\Http\Resources\Insights\TimelineEventData;

/**
 * Firsts, first and last photo per device, and records of the dated items
 * (Feature 085, FR-085-19). Earlier capture wins a tie for firsts and
 * records; later capture wins for "last".
 *
 * Memory grows with the number of devices, not with the number of items.
 */
final class TimelineAccumulator
{
	/** @var array<string,DatedItem> kind → earliest matching item */
	private array $firsts = [];

	/** @var array<string,DeviceSpan> device → first and last item */
	private array $devices = [];

	/** @var array<string,TimelineRecord> kind → record item and value */
	private array $records = [];

	public function add(PhotoRow $row, ?LocalMoment $moment, ?string $device): void
	{
		if (!$moment instanceof LocalMoment || $row->taken_at === null) {
			return;
		}
		$item = new DatedItem($row, $moment);

		$this->first(TimelineEventKind::FIRST_VIDEO, $row->is_video, $item);
		$this->first(TimelineEventKind::FIRST_LOCATED, $row->is_located, $item);
		$this->first(TimelineEventKind::FIRST_WITH_PEOPLE, $row->face_count > 0, $item);
		$this->first(TimelineEventKind::FIRST_HIGHLIGHTED, $row->is_highlighted, $item);
		$this->device($device, $item);

		$this->record(TimelineEventKind::LARGEST_FILE, $row->filesize > 0 ? floatval($row->filesize) : null, $item);
		if ($row->is_video) {
			$this->record(TimelineEventKind::LONGEST_VIDEO, $row->duration, $item);

			return;
		}

		$this->record(TimelineEventKind::HIGHEST_ISO, $row->iso, $item);
		$this->record(TimelineEventKind::LONGEST_EXPOSURE, $row->shutter, $item);
		$this->record(TimelineEventKind::LONGEST_FOCAL, $row->focal, $item);
		$aperture = $row->aperture;
		// Widest aperture is the smallest f-number: compare negated values.
		$this->record(TimelineEventKind::WIDEST_APERTURE, $aperture === null ? null : -$aperture, $item);
	}

	/**
	 * @return TimelineEventData[]
	 */
	public function events(): array
	{
		$events = [];
		foreach ($this->firsts as $kind => $item) {
			$events[] = TimelineEventData::of(TimelineEventKind::from($kind), $item->moment->date, photo_id: $item->row->id);
		}
		foreach ($this->devices as $name => $span) {
			$events[] = TimelineEventData::of(TimelineEventKind::DEVICE_FIRST, $span->first->moment->date, strval($name), photo_id: $span->first->row->id);
			$events[] = TimelineEventData::of(TimelineEventKind::DEVICE_LAST, $span->last->moment->date, strval($name), photo_id: $span->last->row->id);
		}
		foreach ($this->records as $kind => $record) {
			$kind = TimelineEventKind::from($kind);
			$value = $kind === TimelineEventKind::WIDEST_APERTURE ? -$record->value : $record->value;
			$events[] = TimelineEventData::of($kind, $record->item->moment->date, value: $value, photo_id: $record->item->row->id);
		}

		return $events;
	}

	private function first(TimelineEventKind $kind, bool $matches, DatedItem $item): void
	{
		if ($matches && (!isset($this->firsts[$kind->value]) || $item->isEarlierThan($this->firsts[$kind->value]))) {
			$this->firsts[$kind->value] = $item;
		}
	}

	private function device(?string $device, DatedItem $item): void
	{
		if ($device === null) {
			return;
		}

		$this->devices[$device] = isset($this->devices[$device]) ? $this->devices[$device]->with($item) : DeviceSpan::of($item);
	}

	/**
	 * Keeps the item with the highest value; the earlier capture on a tie.
	 */
	private function record(TimelineEventKind $kind, ?float $value, DatedItem $item): void
	{
		if ($value === null) {
			return;
		}

		$current = $this->records[$kind->value] ?? null;
		if ($current === null || $value > $current->value || ($value === $current->value && $item->isEarlierThan($current->item))) {
			$this->records[$kind->value] = new TimelineRecord($item, $value);
		}
	}
}
