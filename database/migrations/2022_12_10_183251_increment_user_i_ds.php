<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration {
	/**
	 * Run the migrations.
	 */
	public function up(): void
	{
		Schema::disableForeignKeyConstraints();
		if (!App::runningUnitTests()) {
			DB::beginTransaction();
		}

		// In the case of pgsql we mark the following foreign keys to be defered after the commit transaction
		// rather than after every requests
		if (DB::getDriverName() === 'pgsql') {
			$this->defer('base_albums', 'base_albums_owner_id_foreign');
			$this->defer('user_base_album', 'user_base_album_user_id_foreign');
			$this->defer('photos', 'photos_owner_id_foreign');
		}

		/** @var User|null $admin */
		$admin = DB::table('users')->find(0);
		if ($admin !== null && ($admin->username === '' || $admin->password === '')) {
			// The admin user (id 0) has never set a username and password, so we remove it.
			// This should only happen on a completely new installation where the admin user is created by the
			// MigrateAdminUser migration and the user has never logged in.
			DB::table('users')->where('id', '=', 0)->delete();
		}

		/** @var User $user */
		/** @phpstan-ignore varTag.type (false positive: https://github.com/phpstan/phpstan/issues/11805) */
		foreach (DB::table('users')->orderByDesc('id')->get() as $user) {
			$old_i_d = $user->id;
			$new_i_d = $old_i_d + 1;
			DB::table('users')->where('id', '=', $old_i_d)->update(['id' => $new_i_d]);
			// update other columns referencing user ID
			DB::table('base_albums')->where('owner_id', '=', $old_i_d)->update(['owner_id' => $new_i_d]);
			DB::table('photos')->where('owner_id', '=', $old_i_d)->update(['owner_id' => $new_i_d]);
			DB::table('user_base_album')->where('user_id', '=', $old_i_d)->update(['user_id' => $new_i_d]);
			DB::table('webauthn_credentials')->where('authenticatable_id', '=', $old_i_d)->update(['authenticatable_id' => $new_i_d]);
			DB::table('users')->delete($old_i_d);
		}

		if (DB::getDriverName() === 'pgsql' && DB::table('users')->count() > 0) {
			// when using PostgreSQL, the new IDs are not updated after incrementing. Thus, we need to reset the index to the greatest ID + 1
			// the sequence is called `users_id_seq1`
			/** @var User $last_user */
			/** @phpstan-ignore varTag.type (false positive: https://github.com/phpstan/phpstan/issues/11805) */
			$last_user = DB::table('users')->orderByDesc('id')->first();
			DB::statement('ALTER SEQUENCE users_id_seq1 RESTART WITH ' . strval($last_user->id + 1));
		}
		if (!App::runningUnitTests()) {
			DB::commit();
		}
		Schema::enableForeignKeyConstraints();
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		Schema::disableForeignKeyConstraints();
		if (!App::runningUnitTests()) {
			DB::beginTransaction();
		}

		// In the case of pgsql we mark the following foreign keys to be defered after the commit transaction
		// rather than after every requests
		if (DB::getDriverName() === 'pgsql') {
			$this->defer('base_albums', 'base_albums_owner_id_foreign');
			$this->defer('user_base_album', 'user_base_album_user_id_foreign');
			$this->defer('photos', 'photos_owner_id_foreign');
		}

		/** @var User $user */
		foreach (User::query()->orderBy('id')->get() as $user) {
			$old_i_d = $user->id;
			$new_i_d = $old_i_d - 1;
			$user->id = $new_i_d;
			$user->incrementing = false;
			$user->save();
			// update other columns referencing user ID
			DB::table('base_albums')->where('owner_id', '=', $old_i_d)->update(['owner_id' => $new_i_d]);
			DB::table('photos')->where('owner_id', '=', $old_i_d)->update(['owner_id' => $new_i_d]);
			DB::table('user_base_album')->where('user_id', '=', $old_i_d)->update(['user_id' => $new_i_d]);
			DB::table('webauthn_credentials')->where('authenticatable_id', '=', $old_i_d)->update(['authenticatable_id' => $new_i_d]);
			DB::table('users')->delete($old_i_d);
		}
		if (!App::runningUnitTests()) {
			DB::commit();
		}
		Schema::enableForeignKeyConstraints();
	}

	/**
	 * Defer a foreign key evalation to the end of a transaction in pgsql.
	 */
	private function defer(string $table_name, string $fk_name): void
	{
		DB::select('ALTER TABLE ' . $table_name . ' ALTER CONSTRAINT ' . $fk_name . ' DEFERRABLE INITIALLY DEFERRED;');
	}
};
