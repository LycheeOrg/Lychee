<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Actions\Insights\Accumulators;

use App\Actions\Insights\Helpers\Device;
use App\Actions\Insights\Helpers\DeviceEntryTally;
use App\Actions\Insights\Helpers\DeviceFocalTally;
use App\Actions\Insights\PhotoRow;
use App\Enum\DeviceCategory;
use App\Http\Resources\Insights\DeviceEntryData;
use App\Http\Resources\Insights\DeviceFocalData;
use App\Http\Resources\Insights\DevicesData;

/**
 * Counts per device, manufacturer and lens (Feature 085, FR-085-12).
 *
 * Entries are keyed by (name, category) so that a manufacturer making both
 * phones and cameras, or a lens used on both, can be filtered by category;
 * the client sums entries of the same name for "all categories".
 */
final class DeviceAccumulator
{
	/** @var array<string,DeviceEntryTally> */
	private array $devices = [];

	/** @var array<string,DeviceEntryTally> */
	private array $manufacturers = [];

	/** @var array<string,DeviceEntryTally> */
	private array $lenses = [];

	/** @var array<string,DeviceFocalTally> */
	private array $focal_lengths = [];

	public function add(PhotoRow $row, Device $device): void
	{
		$lens = trim($row->lens ?? '');

		self::count($this->devices, $device->name, $device->category, $row);
		self::count($this->manufacturers, $device->manufacturer, $device->category, $row);
		self::count($this->lenses, $lens === '' ? null : $lens, $device->category, $row);
		$this->addFocal($row, $device);
	}

	public function toDevices(): DevicesData
	{
		return new DevicesData(
			devices: self::entries($this->devices),
			manufacturers: self::entries($this->manufacturers),
			lenses: self::entries($this->lenses),
			focal_lengths: $this->focalLengths(),
		);
	}

	private function addFocal(PhotoRow $row, Device $device): void
	{
		$focal = $row->is_video ? null : $row->focal;
		if ($focal === null) {
			return;
		}

		$key = self::key($device->name, $device->category);
		$this->focal_lengths[$key] ??= new DeviceFocalTally($device->name, $device->category);
		$this->focal_lengths[$key]->add($focal);
	}

	/**
	 * Devices with a focal length, most photos first.
	 *
	 * @return DeviceFocalData[]
	 */
	private function focalLengths(): array
	{
		$list = array_map(fn (DeviceFocalTally $tally): \App\Http\Resources\Insights\DeviceFocalData => $tally->toData(), array_values($this->focal_lengths));
		usort($list, fn (DeviceFocalData $a, DeviceFocalData $b): int => [array_sum($b->counts), $a->name === null, $a->name ?? ''] <=> [array_sum($a->counts), $b->name === null, $b->name ?? '']);

		return $list;
	}

	/**
	 * @param array<string,DeviceEntryTally> $entries
	 */
	private static function count(array &$entries, ?string $name, DeviceCategory $category, PhotoRow $row): void
	{
		$key = self::key($name, $category);
		$entries[$key] ??= new DeviceEntryTally($name, $category);
		$entries[$key]->add($row);
	}

	/**
	 * Most used first; equal counts by name, unknown last.
	 *
	 * @param array<string,DeviceEntryTally> $entries
	 *
	 * @return DeviceEntryData[]
	 */
	private static function entries(array $entries): array
	{
		$list = array_map(fn (DeviceEntryTally $tally): \App\Http\Resources\Insights\DeviceEntryData => $tally->toData(), array_values($entries));
		usort($list, fn (DeviceEntryData $a, DeviceEntryData $b): int => [$b->all, $a->name === null, $a->name ?? ''] <=> [$a->all, $b->name === null, $b->name ?? '']);

		return $list;
	}

	private static function key(?string $name, DeviceCategory $category): string
	{
		return ($name ?? '') . "\0" . $category->value;
	}
}
