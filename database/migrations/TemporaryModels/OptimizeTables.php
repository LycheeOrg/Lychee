<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Output\ConsoleSectionOutput;

class OptimizeTables
{
	private readonly ConsoleOutput $output;
	private readonly ConsoleSectionOutput $msgSection;
	private readonly string $driverName;

	public function __construct()
	{
		$this->output = new ConsoleOutput();
		$this->msgSection = $this->output->section();
		$connection = Schema::connection(null)->getConnection();
		$this->driverName = $connection->getDriverName();
	}

	/**
	 * Run the optimization.
	 */
	public function exec(): void
	{
		$tables = Schema::getTables();

		match ($this->driverName) {
			'mysql','pgsql','sqlite' => 'print nothing.',
			default => $this->msgSection->writeln('<comment>Warning:</comment> Unknown DBMS; doing nothing.'),
		};

		$sql = match ($this->driverName) {
			'mysql' => 'ANALYZE TABLE ',
			'pgsql' => 'ANALYZE ',
			'sqlite' => 'ANALYZE ',
			default => 'NOTHING',
		};

		if ($sql === 'NOTHING') {
			return;
		}

		foreach ($tables as $table) {
			try {
				DB::statement($sql . $table['name']);
			} catch (\Throwable $th) {
				$this->msgSection->writeln('<error>Error:</error> could not optimize ' . $table['name'] . '.');
				$this->msgSection->writeln('<error>Error:</error> ' . $th->getMessage());
			}
		}
	}

	/**
	 * A helper function that allows to drop an index if exists.
	 *
	 * @param string|string[] $index_name
	 */
	public function dropIndexIfExists(Blueprint $table, string|array $index_name): void
	{
		$index_table_name = !is_array($index_name) ? $index_name : ($table->getTable() . '_' . implode('_', $index_name) . '_index');
		$indexes = collect(Schema::getIndexes($table->getTable()))->map(fn ($a) => $a['name'])->all();
		if (in_array($index_table_name, $indexes, true)) {
			$table->dropIndex($index_table_name);
		}
	}

	/**
	 * A helper function that allows to drop an unique constraint if exists.
	 */
	public function dropUniqueIfExists(Blueprint $table, string $index_name): void
	{
		$indexes = collect(Schema::getIndexes($table->getTable()))->map(fn ($a) => $a['name'])->all();
		if (in_array($index_name, $indexes, true)) {
			$table->dropUnique($index_name);
		}
	}

	/**
	 * A helper function that allows to drop an foreign key if exists.
	 */
	public function dropForeignIfExists(Blueprint $table, string $index_name): void
	{
		if ($this->driverName === 'sqlite') {
			return;
		}

		$fk = collect(Schema::getForeignKeys($table->getTable()))->map(fn ($a) => $a['name'])->all();
		if (in_array($index_name, $fk, true)) {
			$table->dropForeign($index_name);
		}
	}
}