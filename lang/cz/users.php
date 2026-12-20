<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Users page
    |--------------------------------------------------------------------------
    */
    'title' => 'Uživatelé',
    'description' => 'Zde můžete spravovat uživatele této instalace Lychee. Uživatele můžete vytvářet, upravovat a mazat.',
    'create' => 'Vytvořit nového uživatele',
    'username' => 'Přihlašovací jméno',
    'password' => 'Heslo',
    'legend' => 'Legenda',
    'upload_rights' => 'Pokud povoleno, uživatel může nahrávat obsah.',
    'edit_rights' => 'Pokud vybráno, uživatel může měnit svůj profil (přihlašovací jméno, heslo).',
    'share_rights' => 'Je-li vybráno, uživatel může sdílet svá alba s ostatními uživateli a zveřejňovat je.',
    'content_rights' => 'Je-li vybráno, uživatel může upravovat, přesouvat a mazat vlastní obsah.',
    'mcp_rights' => 'Pokud je zaškrtnuto, uživatel může připojit AI asistenty přes MCP server.',
    'upload_trust_level' => 'Úroveň důvěryhodnosti při nahrávání — určuje, jestli je nahraný obsah okamžitě zveřejněný.',

    'quota' => 'Pokud nastaveno, určuje limit objemu nahraných fotografií (v kB).',
    'user_deleted' => 'Uživatel smazán',
    'user_created' => 'Uživatel vytvořen',
    'user_updated' => 'Uživatel aktualizován',
    'change_saved' => 'Změny jsou uloženy!',
    'confirm_delete' => [
        'header' => 'Delete user',
        'message' => 'Delete the user ":username"? Their albums and photos will be transferred to you. This cannot be undone.',
    ],
    'create_edit' => [
        'server_path' => 'Cesta pro import ze serveru',
        'server_path_hint' => 'Prázdné: import ze serveru vypnut. „/“: celý server. Jinak: pouze tato složka a její obsah.',
        'upload_rights' => 'Uživatel může nahrávat obsah.',
        'edit_rights' => 'Uživatel může měnit svůj profil (přihlašovací jméno, heslo).',
        'share_rights' => 'Uživatel může sdílet svá alba.',
        'content_rights' => 'Uživatel může upravovat, přesouvat a mazat vlastní obsah.',
        'mcp_rights' => 'Uživatel může používat MCP server (AI asistenti).',
        'admin_rights' => 'Uživatel má práva administrátora.',
        'upload_trust_level' => 'Úroveň důvěry při nahrávání',
        'upload_trust_level_check' => 'Kontrola – nahraný obsah vyžaduje schválení administrátora.',
        'upload_trust_level_monitor' => 'Dohled - nahraný obsah veřejně přístupný, pokud není označen jako nevhodný.',
        'upload_trust_level_trust_but_verify' => 'Důvěřuj, ale prověřuj – nahrané soubory jsou veřejné; nálezy ke kontrole jsou automaticky schváleny, blokující nálezy lze nastavit.',
        'upload_trust_level_trusted' => 'Důvěryhodný - nahraný obsah je okamžitě zveřejněn.',
        'trust_level_options' => [
            'trusted' => 'Důvěryhodný',
            'trust_but_verify' => 'Důvěřuj, ale prověřuj',
            'monitor' => 'Dohled',
            'check' => 'Kontrola',
        ],
        'quota' => 'Uživatel má nastavený limit objemu.',
        'quota_kb' => 'limit v kB (0 pro přednastavenou hodnotu)',
        'note' => 'Poznámka admina (není veřejně viditelná)',
        'create' => 'Vytvořit',
        'edit' => 'Upravit',
    ],
    'invite' => [
        'button' => 'Pozvat uživatele',
        'links_are_not_revokable' => 'Odkaz pozvánky nelze zrušit.',
        'link_is_valid_x_days' => 'Odkaz je validní %d dní.',
    ],
    'line' => [
        'owner' => 'Vlastník',
        'admin' => 'Administrátor',
        'edit' => 'Upravit',
        'delete' => 'Smazat',
    ],
];
