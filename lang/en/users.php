<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Users page
    |--------------------------------------------------------------------------
    */
    'title' => 'Users',
    'description' => 'Here you can manage the users of your Lychee installation. You can create, edit and delete users.',
    'create' => 'Create a new user',
    'username' => 'Username',
    'password' => 'Password',
    'legend' => 'Legend',
    'upload_rights' => 'When selected, the user can upload content.',
    'edit_rights' => 'When selected, the user can modify their profile (username, password).',
    'share_rights' => 'When selected, the user can share their albums with other users and make them public.',
    'content_rights' => 'When selected, the user can edit, move and delete their own content.',
    'mcp_rights' => 'When selected, the user can connect AI assistants through the MCP server.',
    'upload_trust_level' => 'Upload trust level — controls whether uploads are immediately public.',
    'quota' => 'When set, the user has a space quota for pictures (in kB).',
    'user_deleted' => 'User deleted',
    'user_created' => 'User created',
    'user_updated' => 'User updated',
    'change_saved' => 'Change saved!',
    'confirm_delete' => [
        'header' => 'Delete user',
        'message' => 'Delete the user ":username"? Their albums and photos will be transferred to you. This cannot be undone.',
    ],
    'create_edit' => [
        'server_path' => 'Server import path',
        'server_path_hint' => 'Empty: import from server disabled. "/": the whole server. Otherwise: only this folder and below.',
        'upload_rights' => 'User can upload content.',
        'edit_rights' => 'User can modify their profile (username, password).',
        'share_rights' => 'User can share their albums.',
        'content_rights' => 'User can edit, move and delete their own content.',
        'mcp_rights' => 'User can use the MCP server (AI assistants).',
        'admin_rights' => 'User has admin rights.',
        'upload_trust_level' => 'Upload trust level',
        'upload_trust_level_check' => 'Check – uploads require admin approval before becoming public.',
        'upload_trust_level_monitor' => 'Monitor – upload are publics unless flagged for content.',
        'upload_trust_level_trust_but_verify' => 'Trust but Verify – uploads are public; review findings auto-approved, block findings configurable.',
        'upload_trust_level_trusted' => 'Trusted – uploads are immediately public.',
        'trust_level_options' => [
            'trusted' => 'Trusted',
            'trust_but_verify' => 'Trust but Verify',
            'monitor' => 'Monitor',
            'check' => 'Check',
        ],
        'quota' => 'User has quota limit.',
        'quota_kb' => 'quota in kB (0 for default)',
        'note' => 'Admin note (not publically visible)',
        'create' => 'Create',
        'edit' => 'Edit',
    ],
    'invite' => [
        'button' => 'Invite user',
        'links_are_not_revokable' => 'Invitation links are not revocable.',
        'link_is_valid_x_days' => 'This link is valid for %d days.',
    ],
    'line' => [
        'owner' => 'Owner',
        'admin' => 'Admin user',
        'edit' => 'Edit',
        'delete' => 'Delete',
    ],
];
