<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Sharing page
    |--------------------------------------------------------------------------
    */
    'title' => 'Sharing',
    'info' => 'This page gives an overview of and the ability to edit the sharing rights associated with albums.',
    'album_title' => 'Album title',
    'username' => 'Username',
    'no_data' => 'Sharing list is empty.',
    'filter_placeholder' => 'Search by album title...',
    'hide_empty' => 'Hide albums without shares',
    'screen_too_small' => 'This page requires a larger screen.',
    'share' => 'Share',
    'add_new_access_permission' => 'Add a new access permission',
    'permission_deleted' => 'Permission deleted!',
    'permission_created' => 'Permission created!',
    'permission_edited' => 'Permission updated',
    'propagate' => 'Propagate',
    'propagate_help' => 'Propagate the current access permissions to all descendants<br>(sub-albums and their respective sub-albums etc)',
    'propagate_default' => 'By default, existing permissions (album-user)<br>are updated and the missing ones added.<br>Additional permissions not present in this list are left untouched.',
    'propagate_overwrite' => 'Overwrite the existing permissions instead of updating.<br>This will also remove all permissions not present in this list.',
    'propagate_warning' => 'This action cannot be undone.',
    'permission_overwritten' => 'Propagation successful! Permission overwritten!',
    'permission_updated' => 'Propagation successful! Permission updated!',
    'bluk_share' => 'Bulk share',
    'bulk_share_instr' => 'Select multiple albums and users to share with.',
    'albums' => 'Albums',
    'users' => 'Users',
    'no_users' => 'No selectable users.',
    'no_albums' => 'No selectable albums.',
    'grants' => [
        'read' => 'Grants read access',
        'original' => 'Grants access to original photo',
        'download' => 'Grants download',
        'upload' => 'Grants upload',
        'edit' => 'Grants edit',
        'move' => 'Grants move, copy and merge',
        'highlight' => 'Grants highlight',
        'cull' => 'Grants pick, reject and colour labels',
        'delete' => 'Grants delete',
    ],
];
