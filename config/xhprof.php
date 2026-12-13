<?php

declare(strict_types=1);

return [
	'enabled' => env('XHPROF_ENABLED', false),

	'skip' => [
		'/__clockwork/',
		'/_debugbar/',
	],
];
