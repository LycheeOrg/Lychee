<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

namespace App\Console\Commands;

use App\Assets\Features;
use App\Console\Commands\Utilities\Colorize;
use App\Enum\ConfigType;
use App\Enum\SizeVariantType;
use App\Enum\StorageDiskType;
use App\Exceptions\UnexpectedException;
use App\Models\Configs;
use App\Models\Face;
use App\Models\Photo;
use App\Models\SizeVariant;
use App\Models\Track;
use App\Services\SiteImages;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Local\LocalFilesystemAdapter;
use function Safe\preg_match;
use function Safe\readlink;
use function Safe\unlink;
use Symfony\Component\Console\Exception\ExceptionInterface as SymfonyConsoleException;

class Ghostbuster extends Command
{
	/**
	 * Add color to the command line output.
	 */
	private readonly Colorize $col;

	/**
	 * The name and signature of the console command.
	 *
	 * @var string
	 */
	protected $signature = 'lychee:ghostbuster
	{--removeDeadSymLinks=0 : Removes dead symlinks and the photos pointing to them}
	{--removeZombiePhotos=0 : Removes photos pointing to non-existing files}
	{--dryrun=1 : Dry Run default is True}';

	/**
	 * The console command description.
	 *
	 * @var string
	 */
	protected $description = 'Physically remove pictures which are not in the database';

	/**
	 * Create a new command instance.
	 *
	 * @throws SymfonyConsoleException
	 */
	public function __construct(Colorize $colorize)
	{
		parent::__construct();

		$this->col = $colorize;
	}

	/**
	 * Execute the console command.
	 */
	public function handle(SiteImages $site_images): int
	{
		try {
			// The asymmetry in the three lines below regarding `=== true`
			// and `!== false` is by intention for improved safety.
			// `filter_var` is tri-state and returns `null` for an
			//  unrecognized boolean value.
			// In case of errors, i.e. in the `null` case, we want the first
			// two to default to `false` and the third to default to `true`.
			$remove_dead_sym_links = filter_var($this->option('removeDeadSymLinks'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === true;
			$remove_zombie_photos = filter_var($this->option('removeZombiePhotos'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === true;
			$dryrun = filter_var($this->option('dryrun'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== false;
			$upload_disk = Features::active('use-s3')
				? Storage::disk(StorageDiskType::S3->value)
				: Storage::disk(StorageDiskType::LOCAL->value);
			$is_local_disk = $upload_disk->getAdapter() instanceof LocalFilesystemAdapter;

			$this->line('');
			if (!$is_local_disk) {
				$this->line($this->col->red('Using non-local disk to store images, USE AT YOUR OWN RISKS! This code is not battle tested.'));
				$this->line('');
			}

			if ($remove_dead_sym_links && !$is_local_disk) {
				$this->line($this->col->yellow('Removal of dead symlinks requested, but filesystem does not support symlinks.'));
				$this->line('Proceeding as if removeDeadSymlinks was not set.');
				$this->line('');
				$remove_dead_sym_links = false;
			}
			if ($remove_dead_sym_links) {
				$this->line('Also parsing database for photos with dead symbolic links.');
				$this->line($this->col->yellow('This may modify the database.'));
				$this->line('');
			}
			if (!$dryrun) {
				$this->line($this->col->red("This is not a drill! Let's delete those files!"));
				$this->line('');
			}

			/** @var string[] $filenames */
			$filenames = $upload_disk->allFiles();

			$total_dead_sym_links = 0;
			$total_files = 0;
			$total_db_entries = 0;

			/** @var string $filename */
			foreach ($filenames as $filename) {
				if (str_contains($filename, 'index.html')) {
					continue;
				}

				$is_dead_symlink = false;
				if ($is_local_disk) {
					$full_path = $upload_disk->path($filename);
					$is_dead_symlink = is_link($full_path) && !file_exists(readlink($full_path));
				}

				// Every version: files of older versions are not orphans (Feature 134, FR-134-06).
				/** @var Collection<int,SizeVariant> $size_variants */
				$size_variants = SizeVariant::allVersions()
					->with('photo')
					->where('short_path', '=', $filename)
					->get();

				if ($is_dead_symlink && $remove_dead_sym_links) {
					$total_dead_sym_links++;
					if ($dryrun) {
						$this->line(str_pad($filename, 50) . $this->col->red(' is dead symlink and would be removed') . '.');
					} else {
						// Laravel apparently doesn't think dead symlinks 'exist', so use low-level commands
						unlink($upload_disk->path($filename));
						$this->line(str_pad($filename, 50) . $this->col->red(' removed') . '.');
						$total_db_entries += $size_variants->count();
						/** @var SizeVariant $size_variant */
						foreach ($size_variants as $size_variant) {
							$this->removeOwnerOf($size_variant);
						}
					}
				} elseif ($size_variants->count() === 0 && !$this->isInUse($filename)) {
					// Remove orphaned files
					if ($dryrun) {
						$total_files++;
						$this->line(str_pad($filename, 50) . $this->col->red(' would be removed') . '.');
					} elseif ($this->deleteOrphan($upload_disk, $filename, $site_images)) {
						$total_files++;
						$this->line(str_pad($filename, 50) . $this->col->red(' removed') . '.');
					}
				}
			}
			$this->line('');

			if ($remove_zombie_photos) {
				// Older versions too; pending sets belong to a running upload (Feature 134).
				$size_variants = SizeVariant::allVersions()
					->with('photo')
					->where('version', '>=', SizeVariant::CURRENT_VERSION)
					->get();
				/** @var SizeVariant $size_variant */
				foreach ($size_variants as $size_variant) {
					if ($size_variant->getFile()->exists()) {
						continue;
					}
					$total_db_entries++;
					if ($dryrun) {
						$this->line(str_pad($size_variant->short_path, 50) . $this->col->red(' does not exist and photo would be removed') . '.');
					} else {
						if ($size_variant->type === SizeVariantType::ORIGINAL) {
							$this->removeOwnerOf($size_variant);
						} else {
							$size_variant->delete();
						}
						$this->line(str_pad($size_variant->short_path, 50) . $this->col->red(' removed') . '.');
					}
				}
			}

			$total = $total_dead_sym_links + $total_files + $total_db_entries;
			if ($total === 0) {
				$this->line($this->col->green('No pictures found to be deleted'));
			}
			if ($total > 0 && $dryrun) {
				$this->line($total_dead_sym_links . ' dead symbolic links would be deleted.');
				$this->line($total_files . ' files would be deleted.');
				$this->line($total_db_entries . ' photos would be deleted or sanitized');
				$this->line('');
				$this->line("Rerun the command '" . $this->col->yellow('php artisan lychee:ghostbuster --removeDeadSymLinks ' . ($remove_dead_sym_links ? '1' : '0') . ' --removeZombiePhotos ' . ($remove_zombie_photos ? '1' : '0') . ' --dryrun 0') . "' to effectively remove the files.");
			}
			if ($total > 0 && !$dryrun) {
				$this->line($total_dead_sym_links . ' dead symbolic links have been deleted.');
				$this->line($total_files . ' files have been deleted.');
				$this->line($total_db_entries . ' photos have been deleted or sanitized');
			}

			return 0;
		} catch (SymfonyConsoleException|\LogicException $e) {
			throw new UnexpectedException($e);
		}
	}

	/**
	 * A file no `short_path` names may still be in use (Feature 141): an album
	 * track, a face crop, a site image (Feature 146) or a watermarked copy. One indexed query, no list in memory.
	 */
	private function isInUse(string $filename): bool
	{
		if (str_starts_with($filename, 'tracks/')) {
			return Track::query()->where('file_name', '=', $filename)->exists();
		}

		// The crop layout of FaceDetectionController: faces/<2>/<2>/<token>.jpg, the folders being the token's first four characters.
		if (preg_match('#^faces/(\w{2})/(\w{2})/(\1\2\w*)\.jpg$#', $filename, $matches) === 1) {
			return Face::query()->where('crop_token', '=', $matches[3])->exists();
		}

		if (str_starts_with($filename, SiteImages::FOLDER . '/')) {
			return Configs::query()->where('type_range', '=', ConfigType::SITE_IMAGE->value)->where('value', '=', SiteImages::MARKER_PREFIX . substr($filename, strlen(SiteImages::FOLDER) + 1))->exists();
		}

		return SizeVariant::allVersions()->where('short_path_watermarked', '=', $filename)->exists();
	}

	/**
	 * A site image is checked again and deleted under the lock of the site image key rows,
	 * so a save of its marker either commits first or waits (Feature 146, FR-146-12).
	 */
	private function deleteOrphan(Filesystem $upload_disk, string $filename, SiteImages $site_images): bool
	{
		if (!str_starts_with($filename, SiteImages::FOLDER . '/')) {
			return $upload_disk->delete($filename);
		}

		return DB::transaction(function () use ($upload_disk, $filename, $site_images): bool {
			$site_images->lock();

			return !$this->isInUse($filename) && $upload_disk->delete($filename);
		});
	}

	/**
	 * A broken file of the current version removes its photo, as before;
	 * one of an older version removes that variant only (Feature 134).
	 */
	private function removeOwnerOf(SizeVariant $size_variant): void
	{
		// A live video is not the photo: only its own row goes (Feature 137, FR-137-07).
		if ($size_variant->version === SizeVariant::CURRENT_VERSION && $size_variant->type !== SizeVariantType::LIVE) {
			$size_variant->photo->delete();

			return;
		}

		$size_variant->delete();
	}
}