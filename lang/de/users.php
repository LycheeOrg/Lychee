<?php
return [
    /*
    |--------------------------------------------------------------------------
    | Users page
    |--------------------------------------------------------------------------
    */
    'title' => 'Benutzer',
    'description' => 'Hier können die Benutzer der Lychee-Installation verwaltet werden. Es können Benutzer angelegt, bearbeitet und gelöscht werden.',
    'create' => 'Einen neuen Benutzer anlegen',
    'username' => 'Benutzername',
    'password' => 'Passwort',
    'legend' => 'Legende',
    'upload_rights' => 'Wenn diese Option ausgewählt ist, kann der Benutzer Inhalte hochladen.',
    'edit_rights' => 'Wenn diese Option ausgewählt ist, kann der Benutzer sein Profil (Benutzername, Passwort) ändern.',
    'share_rights' => 'Wenn ausgewählt, kann der Benutzer seine Alben mit anderen Benutzern teilen und öffentlich machen.',
    'content_rights' => 'Wenn ausgewählt, kann der Benutzer seine eigenen Inhalte bearbeiten, verschieben und löschen.',
    'mcp_rights' => 'Wenn ausgewählt, kann der Benutzer KI-Assistenten über den MCP-Server verbinden.',
    'upload_trust_level' => 'Vertrauensstufe für Uploads – Legt fest, ob Uploads sofort öffentlich zugänglich sind.',
    'quota' => 'Wenn diese Option gesetzt ist, verfügt der Benutzer über ein Platzkontingent für Bilder (in kB).',
    'user_deleted' => 'Benutzer gelöscht',
    'user_created' => 'Benutzer erstellt',
    'user_updated' => 'Benutzer aktualisiert',
    'change_saved' => 'Änderung gespeichert!',
    'confirm_delete' => [
        'header' => 'Delete user',
        'message' => 'Delete the user ":username"? Their albums and photos will be transferred to you. This cannot be undone.',
    ],
    'create_edit' => [
        'server_path' => 'Server-Importpfad',
        'server_path_hint' => 'Leer: Import vom Server deaktiviert. „/“: der ganze Server. Sonst: nur dieser Ordner und darunter.',
        'upload_rights' => 'Benutzer können Inhalte hochladen.',
        'edit_rights' => 'Der Benutzer kann sein Profil (Benutzername, Passwort) ändern.',
        'share_rights' => 'Der Benutzer kann seine Alben teilen.',
        'content_rights' => 'Der Benutzer kann eigene Inhalte bearbeiten, verschieben und löschen.',
        'mcp_rights' => 'Der Benutzer kann den MCP-Server nutzen (KI-Assistenten).',
        'admin_rights' => 'Der Benutzer hat Administratorrechte.',
        'upload_trust_level' => 'Vertrauensstufe zum hochladen',
        'upload_trust_level_check' => 'Prüfen - Uploads müssen erst vom Administrator genehmigt werden, bevor sie veröffentlicht werden.',
        'upload_trust_level_monitor' => 'Überwachen – Uploads sind öffentlich, es sei denn, sie werden wegen ihres Inhalts gemeldet.',
        'upload_trust_level_trust_but_verify' => 'Vertrauen ist gut, Kontrolle ist besser – Uploads sind öffentlich; positive Prüfungsergebnisse werden automatisch genehmigt, negative Ergebnisse sind konfigurierbar.',
        'upload_trust_level_trusted' => 'Vertrauenswürdig – Uploads sind sofort öffentlich.',
        'trust_level_options' => [
            'trusted' => 'Vertrauenswürdig',
            'trust_but_verify' => 'Vertrauen ist gut, Kontrolle ist besser',
            'monitor' => 'Überwachen',
            'check' => 'Prüfen',
        ],
        'quota' => 'Benutzer hat Kontingentgrenze.',
        'quota_kb' => 'Kontingent in kB (0 für Standardkontingent)',
        'note' => 'Verwaltungshinweis (nicht öffentlich sichtbar)',
        'create' => 'Erstellen',
        'edit' => 'Bearbeiten',
    ],
    'invite' => [
        'button' => 'Benutzer einladen',
        'links_are_not_revokable' => 'Einladungslinks sind nicht widerrufbar.',
        'link_is_valid_x_days' => 'Dieser Link ist für %d Tage gültig.',
    ],
    'line' => [
        'owner' => 'Besitzer',
        'admin' => 'Administrator',
        'edit' => 'Bearbeiten',
        'delete' => 'Löschen',
    ],
];
