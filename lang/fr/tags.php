<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Page des tags
    |--------------------------------------------------------------------------
    */
    'title' => 'Tags',
    'description' => 'Gérez vos tags ici. Vous pouvez renommer, fusionner et supprimer des tags.<br>Le nombre indique combien de photos sont associées à ce tag.',
    'no_tags' => 'Aucun tag trouvé.',
    'loading' => 'Chargement des tags...',
    'fetch_error' => 'Échec de la récupération des tags.',
    'rename' => 'Renommer',
    'merge' => 'Fusionner',
    'delete' => 'Supprimer',

    'column_name' => 'Nom',
    'column_photos' => 'Photos',
    'column_albums' => 'Albums',

    'delete_confirm' => 'Êtes-vous sûr de vouloir supprimer le tag “%s” ?',
    'delete_confirm_multiple' => 'Êtes-vous sûr de vouloir supprimer ces %d tags ?',
    'delete_warning' => 'Cette action est irréversible ! Toutes les photos associées à ce tag n’auront plus ce tag.',
    'deleted' => 'Tag supprimé avec succès',
    'delete_error' => 'Échec de la suppression des tags : :error',
    'unknown_error' => 'Erreur inconnue',

    'merge_confirm' => 'Êtes-vous sûr de vouloir fusionner le tag “%s” avec le tag “%s” ?',
    'merge_warning' => 'Cette action est irréversible ! Toutes les photos associées au tag source seront déplacées vers le tag de destination.',
    'merged' => 'Tags fusionnés avec succès',

    'rename_tag' => 'Renommer le tag',
    'renamed' => 'Tag renommé avec succès',
];