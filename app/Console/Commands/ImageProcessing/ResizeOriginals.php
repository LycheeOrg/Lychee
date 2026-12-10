<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Console\Commands\ImageProcessing;

use App\Actions\Photo\ResizeOriginal\OversizedOriginalsQuery;
use App\Actions\Photo\ResizeOriginal\ResizeSettings;
use App\DTO\ImageDimension;
use App\Image\ResizeTarget;
use App\Jobs\ResizeOriginalJob;
use App\Models\Photo;
use App\Models\SizeVariant;
use App\Repositories\ConfigManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Resizes existing originals above the auto-resize limits (Feature 126, FR-126-09).
 */
class ResizeOriginals extends Command
{
	/**
	 * The name and signature of the console command.
	 *
	 * @var string
	 */
	protected $signature = 'lychee:resize-originals
		{limit=100 : number of originals to resize}
		{--dry-run : list the originals and their new size without resizing them}';

	/**
	 * The console command description.
	 *
	 * @var string
	 */
	protected $description = 'Resize existing originals larger than the auto-resize limits (not reversible)';

	public function handle(ConfigManager $config_manager, OversizedOriginalsQuery $oversized): int
	{
		// Laravel drops a negative LIMIT: the query would then select every original.
		$limit = $this->limit();
		if ($limit === null) {
			$this->error('The limit must be a positive integer.');

			return self::FAILURE;
		}

		$settings = ResizeSettings::fromConfig($config_manager);
		if (!$settings->existingAllowed()) {
			$this->error('Resizing existing originals needs "Resize the original image at upload" and "Allow resizing photos already in the library" on, a non-zero limit, a Supporter Edition licence and v8.');

			return self::FAILURE;
		}

		$photos = $oversized->query($settings)->with('size_variants')->limit($limit)->get();
		if ($photos->isEmpty()) {
			$this->line('No originals exceed the limits.');

			return self::SUCCESS;
		}

		if ($this->option('dry-run') === true) {
			$photos->each(fn (Photo $photo) => $this->line(self::describe($photo, $settings)));
			$this->info(sprintf('%d original(s) would be resized.', $photos->count()));

			return self::SUCCESS;
		}

		$queued = $photos->filter(fn (Photo $photo): bool => $this->queue($photo, $settings))->count();
		$this->info(sprintf('%d original(s) queued for resizing.', $queued));

		return self::SUCCESS;
	}

	/**
	 * A dispatch error is reported and the loop goes on (FR-126-09).
	 */
	private function queue(Photo $photo, ResizeSettings $settings): bool
	{
		$this->line(self::describe($photo, $settings));
		try {
			ResizeOriginalJob::dispatch($photo);

			return true;
		} catch (\Exception $e) {
			$this->error('The resize of photo ' . $photo->id . ' could not be queued: ' . $e->getMessage());
			Log::error('Error dispatching the resize of the original of photo ' . $photo->id, ['exception' => $e]);

			return false;
		}
	}

	/**
	 * The `limit` argument, or null when it is not an integer of at least 1.
	 */
	private function limit(): ?int
	{
		$limit = filter_var($this->argument('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

		return $limit === false ? null : $limit;
	}

	/**
	 * "<photo id>: <width> × <height> → <new width> × <new height>".
	 */
	private static function describe(Photo $photo, ResizeSettings $settings): string
	{
		/** @var SizeVariant $original the query only returns photos with an original */
		$original = $photo->size_variants->getOriginal();
		$current = new ImageDimension($original->width, $original->height);
		$target = ResizeTarget::compute($current, $settings->max_long_edge, $settings->max_short_edge) ?? $current;

		return sprintf('%s: %d × %d → %d × %d', $photo->id, $current->width, $current->height, $target->width, $target->height);
	}
}
