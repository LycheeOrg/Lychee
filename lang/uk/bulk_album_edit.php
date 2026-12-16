<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

return [
    /*
    |--------------------------------------------------------------------------
    | Bulk Album Edit admin page
    |--------------------------------------------------------------------------
    */

    'title' => 'Масове редагування альбомів',
    'description' => 'Редагуйте метадані та налаштування видимості кількох альбомів одночасно.',
    'warning' => 'Зміни, внесені тут, застосовуються негайно, і їх неможливо скасувати. Альбоми тегів не показуються.',

    // Table columns
    'col_title' => 'Назва',
    'col_owner' => 'Власник',
    'col_license' => 'Ліцензія',
    'col_is_nsfw' => 'Чутливий',
    'col_is_public' => 'Публічний',
    'col_is_link_required' => 'Посилання',
    'col_grants_full_photo_access' => 'Повне фото',
    'col_grants_download' => 'Завантаження',
    'col_grants_upload' => 'Вивантаження',
    'col_photo_sorting' => 'Сортування фото',
    'col_album_sorting' => 'Сортування альбомів',
    'col_created_at' => 'Створено',
    'taken_range' => 'Знято: :range',
    'taken_none' => 'Немає даних',

    // Filter
    'filter_placeholder' => 'Пошук за назвою...',

    // Pagination
    'per_page' => 'На сторінці',
    'total_selected' => 'Вибрано альбомів: :n|Вибрано альбомів: :n',
    'select_all_page' => 'Вибрати всі на цій сторінці',
    'select_all_matching' => 'Вибрати всі відповідні',
    'cap_warning' => 'Вибрано лише перші 1000 альбомів.',

    // Mode toggle
    'mode_paginated' => 'Посторінково',
    'mode_infinite' => 'Нескінченне прокручування',

    // Action buttons
    'action_delete' => 'Видалити',
    'action_set_owner' => 'Призначити власника',
    'action_edit_fields' => 'Редагувати поля',

    // Edit Fields modal
    'edit_fields_title' => 'Редагувати поля',
    'edit_fields_description' => 'Буде оновлено лише позначені поля. Порожні значення очищують поле.',
    'section_metadata' => 'Метадані',
    'section_visibility' => 'Видимість',
    'field_description' => 'Опис',
    'field_copyright' => 'Авторське право',
    'field_license' => 'Ліцензія',
    'field_photo_layout' => 'Макет фото',
    'field_photo_sorting_col' => 'Стовпець сортування фото',
    'field_photo_sorting_order' => 'Порядок сортування фото',
    'field_album_sorting_col' => 'Стовпець сортування альбомів',
    'field_album_sorting_order' => 'Порядок сортування альбомів',
    'field_album_thumb_aspect_ratio' => 'Співвідношення сторін мініатюр',
    'field_album_timeline' => 'Хронологія альбомів',
    'field_photo_timeline' => 'Хронологія фото',
    'field_published_at' => 'Дата публікації в стрічці',
    'field_is_nsfw' => 'Чутливий',
    'field_is_public' => 'Публічний',
    'field_is_link_required' => 'Потрібне посилання',
    'field_grants_full_photo_access' => 'Повний доступ до фото',
    'field_grants_download' => 'Завантаження',
    'field_grants_upload' => 'Вивантаження (SE)',
    'apply' => 'Застосувати',
    'cancel' => 'Скасувати',

    // Set Owner modal
    'set_owner_title' => 'Призначити власника',
    'set_owner_description' => 'Усі вибрані альбоми буде переміщено на кореневий рівень, а їхніх нащадків також буде передано.',
    'set_owner_select_user' => 'Виберіть нового власника',
    'transfer' => 'Передати',

    // Delete confirmation modal
    'delete_title' => 'Видалити альбоми',
    'delete_confirm' => 'Ви збираєтеся безповоротно видалити альбом (:count) з усіма його вкладеними альбомами та фото. Цю дію неможливо скасувати.|Ви збираєтеся безповоротно видалити альбоми (:count) з усіма їхніми вкладеними альбомами та фото. Цю дію неможливо скасувати.',
    'confirm_delete' => 'Підтвердити видалення',

    // Toasts
    'success_patch' => 'Альбоми успішно оновлено.',
    'success_set_owner' => 'Право власності успішно передано.',
    'success_delete' => 'Альбоми успішно видалено.',
    'error_load' => 'Не вдалося завантажити альбоми.',
    'error_load_ids' => 'Не вдалося завантажити ID альбомів.',
    'error_patch' => 'Не вдалося оновити альбоми.',
    'error_missing_timezone' => 'Будь ласка, виберіть часовий пояс для дати публікації.',
    'error_set_owner' => 'Не вдалося передати право власності.',
    'error_delete' => 'Не вдалося видалити альбоми.',
    'error_load_users' => 'Не вдалося завантажити користувачів.',
];
