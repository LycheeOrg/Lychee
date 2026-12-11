<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

declare(strict_types=1);

namespace App\Constants;

class AccessPermissionConstants
{
	// computed table name
	public const COMPUTED_ACCESS_PERMISSIONS = 'computed_access_permissions';
	public const ACCESS_PERMISSIONS = 'access_permissions';

	// Id names
	public const BASE_ALBUM_ID = 'base_album_id';
	public const USER_ID = 'user_id';
	public const USER_GROUP_ID = 'user_group_id';

	// Attributes name
	public const IS_LINK_REQUIRED = 'is_link_required';
	public const GRANTS_FULL_PHOTO_ACCESS = 'grants_full_photo_access';
	public const GRANTS_DOWNLOAD = 'grants_download';
	public const GRANTS_UPLOAD = 'grants_upload';
	public const GRANTS_EDIT = 'grants_edit';
	public const GRANTS_DELETE = 'grants_delete';
	public const GRANTS_MOVE = 'grants_move';
	public const GRANTS_HIGHLIGHT = 'grants_highlight';
	public const GRANTS_CULL = 'grants_cull';
	public const PASSWORD = 'password';

	// Generated columns (see database/migrations/2026_07_01_120000_deduplicate_and_constrain_access_permissions.php).
	// MySQL rejects explicit inserts into STORED generated columns, so these
	// must never be copied via Model::replicate().
	public const USER_ID_UNIQUE_KEY = 'user_id_unique_key';
	public const USER_GROUP_ID_UNIQUE_KEY = 'user_group_id_unique_key';
}