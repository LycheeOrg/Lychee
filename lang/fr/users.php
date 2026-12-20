<?php

return [
    /* --------------------------------------------------------------------------
    | Users page
    |-------------------------------------------------------------------------- */
    'title' => 'Utilisateurs',
    'description' => 'Ici, vous pouvez gérer les utilisateurs de votre installation Lychee. Vous pouvez créer, modifier et supprimer des utilisateurs.',
    'create' => 'Créer un nouvel utilisateur',
    'username' => 'Nom d’utilisateur',
    'password' => 'Mot de passe',
    'legend' => 'Légende',
    'upload_rights' => 'Si cette option est cochée, l’utilisateur peut téléverser du contenu.',
    'edit_rights' => 'Si cette option est cochée, l’utilisateur peut modifier son profil (nom d’utilisateur, mot de passe).',
    'share_rights' => 'Si cette option est cochée, l’utilisateur peut partager ses albums avec d’autres utilisateurs et les rendre publics.',
    'content_rights' => 'Si cette option est cochée, l’utilisateur peut modifier, déplacer et supprimer son propre contenu.',
    'mcp_rights' => 'Si cette option est cochée, l’utilisateur peut connecter des assistants IA via le serveur MCP.',
    'upload_trust_level' => 'Niveau de confiance des téléversements — détermine si les téléversements deviennent immédiatement publics.',

    'quota' => 'Si défini, l’utilisateur dispose d’un quota d’espace pour les photos (en Ko).',
    'user_deleted' => 'Utilisateur supprimé',
    'user_created' => 'Utilisateur créé',
    'user_updated' => 'Utilisateur mis à jour',
    'change_saved' => 'Changement enregistré !',
    'confirm_delete' => [
        'header' => 'Delete user',
        'message' => 'Delete the user ":username"? Their albums and photos will be transferred to you. This cannot be undone.',
    ],
    'create_edit' => [
        'server_path' => 'Chemin d’import serveur',
        'server_path_hint' => 'Vide : import depuis le serveur désactivé. « / » : tout le serveur. Sinon : uniquement ce dossier et ses sous-dossiers.',
        'upload_rights' => 'L’utilisateur peut téléverser du contenu.',
        'edit_rights' => 'L’utilisateur peut modifier son nom d’utilisateur et son mot de passe.',
        'share_rights' => 'L’utilisateur peut partager ses albums.',
        'content_rights' => 'L’utilisateur peut modifier, déplacer et supprimer son propre contenu.',
        'mcp_rights' => 'L’utilisateur peut utiliser le serveur MCP (assistants IA).',
        'admin_rights' => 'L’utilisateur peut administrer Lychee.',
        'upload_trust_level' => 'Niveau de confiance des téléversements',
        'upload_trust_level_check' => 'Vérifier – les téléversements nécessitent l’approbation d’un administrateur avant de devenir publics.',
        'upload_trust_level_monitor' => 'Surveiller – les téléversements sont publics, sauf s’ils sont signalés pour leur contenu.',
        'upload_trust_level_trust_but_verify' => 'Confiance vérifiée – les téléversements sont publics ; les éléments signalés pour vérification sont automatiquement approuvés, ceux signalés pour blocage restent configurables.',
        'upload_trust_level_trusted' => 'De confiance – les téléversements sont immédiatement publics.',
        'trust_level_options' => [
            'trusted' => 'De confiance',
            'trust_but_verify' => 'Confiance vérifiée',
            'monitor' => 'Surveiller',
            'check' => 'Vérifier',
        ],
        'quota' => 'Quota d’espace (en Ko).',
        'quota_kb' => 'quota en Ko (0 par défaut)',
        'note' => 'Note admin (non visible publiquement)',
        'create' => 'Créer',
        'edit' => 'Éditer',
    ],
    'invite' => [
        'button' => 'Inviter un utilisateur',
        'links_are_not_revokable' => 'Les liens d’invitation ne sont pas révocables.',
        'link_is_valid_x_days' => 'Ce lien est valable pendant %d jours.',
    ],
    'line' => [
        'owner' => 'Propriétaire',
        'admin' => 'Utilisateur administrateur',
        'edit' => 'Éditer',
        'delete' => 'Supprimer',
    ],
];
