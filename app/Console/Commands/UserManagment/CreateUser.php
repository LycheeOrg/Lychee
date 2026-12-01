<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Console\Commands\UserManagment;

use App\Actions\User\Create;
use App\Contracts\Exceptions\ExternalLycheeException;
use App\Models\User;
use Illuminate\Console\Command;

class CreateUser extends Command
{
	private Create $create;

	/**
	 * The name and signature of the console command.
	 *
	 * @var string
	 */
	protected $signature =
		'lychee:create_user ' .
		'{username : username of the new user} ' .
		'{password? : password of the new user (prefer the LYCHEE_CREATE_USER_PASSWORD environment variable to avoid exposing it in the process list)} ' .
		'{--may-edit-own-settings : user can edit own settings}  ' .
		'{--may-upload : user may upload} ' .
		'{--may-share : user may share their albums} ' .
		'{--may-edit : user may edit, move and delete their own content} ' .
		'{--may-use-mcp : user may use the MCP server (AI assistants)} ' .
		'{--may-administrate : user is an admin} ';

	/**
	 * The console command description.
	 *
	 * @var string
	 */
	protected $description = 'Create a new user with the given username and password. If no user exists yet, this user will be an admin.';

	/**
	 * Create a new command instance.
	 */
	public function __construct(Create $create)
	{
		parent::__construct();
		$this->create = $create;
	}

	/**
	 * Execute the console command.
	 *
	 * @return int
	 *
	 * @throws ExternalLycheeException
	 */
	public function handle(): int
	{
		$username = strval($this->argument('username'));
		$password = $this->argument('password');
		if ($password === null || $password === '') {
			$password = getenv('LYCHEE_CREATE_USER_PASSWORD');
		}
		if (!is_string($password) || $password === '') {
			$this->error('A password must be provided as argument or via the LYCHEE_CREATE_USER_PASSWORD environment variable.');

			return 1;
		}

		$count = User::query()->count();
		$is_first_user = $count < 1;

		$may_administrate = $is_first_user || $this->option('may-administrate') === true;
		$may_edit_own_settings = $may_administrate || $this->option('may-edit-own-settings') === true;
		$may_upload = $may_administrate || $this->option('may-upload') === true;

		$user = $this->create->do(
			username: $username,
			password: $password,
			may_upload: $may_upload,
			may_edit_own_settings: $may_edit_own_settings,
			server_path: $is_first_user ? '/' : null,
			// Upload implies both (FR-118-22), enforced by Create.
			may_share: $this->option('may-share') === true,
			may_edit: $this->option('may-edit') === true,
			may_use_mcp: $this->option('may-use-mcp') === true);
		$user->may_administrate = $may_administrate;
		$user->save();

		$this->line(sprintf('Successfully created%s user %s ', $may_administrate ? ' admin' : '', $username));

		return 0;
	}
}
