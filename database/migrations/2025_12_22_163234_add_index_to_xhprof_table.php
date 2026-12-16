<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddIndexToXHProfTable extends Migration
{
	/**
	 * Run the migrations.
	 */
	public function up(): void
	{
		if (DB::connection()->getDriverName() !== 'mysql') {
			return;
		}

		Schema::table('details', function (Blueprint $table): void {
			$table->dropColumn('idcount');
			$table->char('id', 64)->primary()->change();
		});
	}

	/**
	 * Reverse the migrations.
	 */
	public function down(): void
	{
		if (DB::connection()->getDriverName() !== 'mysql') {
			return;
		}

		Schema::table('details', function (Blueprint $table): void {
			$table->dropPrimary();
		});

		Schema::table('details', function (Blueprint $table): void {
			$table->id('idcount');
			$table->char('id', 64)->change();
		});
	}
}
