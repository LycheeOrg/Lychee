<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

return [
    /*
    |--------------------------------------------------------------------------
    | Landing page extra links (admin CRUD)
    |--------------------------------------------------------------------------
    */

    'title' => 'Додаткові посилання',
    'description' => 'Керуйте довільним упорядкованим списком додаткових посилань, що показуються в навігації та/або нижньому колонтитулі головної сторінки.',

    // Empty state
    'no_links' => 'Додаткових посилань ще не налаштовано.',
    'create_first' => 'Створіть своє перше посилання',

    // Table columns
    'col_label' => 'Підпис',
    'col_url' => 'URL',
    'col_placement' => 'Розташування',
    'col_enabled' => 'Увімкнено',
    'col_actions' => 'Дії',

    // Placement labels
    'placement_nav' => 'Навігація',
    'placement_footer' => 'Нижній колонтитул',
    'placement_both' => 'Навігація та нижній колонтитул',

    // Built-in links (Gallery, Contact)
    'badge_built_in' => 'Вбудоване',
    'built_in_cannot_delete' => 'Це вбудоване посилання не можна видалити. Натомість вимкніть його або змініть його порядок, як і будь-якого іншого посилання.',
    'built_in_url_hint' => 'Це вбудоване посилання, і його адресу не можна змінити.',

    // Buttons
    'create' => 'Створити посилання',
    'edit' => 'Редагувати',
    'delete' => 'Видалити',
    'cancel' => 'Скасувати',
    'save' => 'Зберегти',

    // Form fields
    'field_label' => 'Підпис',
    'field_label_placeholder' => 'напр. Instagram',
    'field_url' => 'URL',
    'field_url_placeholder' => 'https://example.com',
    'field_placement' => 'Розташування',
    'field_open_in_new_tab' => 'Відкривати в новій вкладці',
    'field_enabled' => 'Увімкнено',

    // Modal titles
    'modal_create_title' => 'Створити посилання',
    'modal_edit_title' => 'Редагувати посилання',

    // Delete confirmation
    'confirm_delete_header' => 'Видалити посилання',
    'confirm_delete_message' => 'Ви впевнені, що хочете видалити посилання «:label»? Цю дію неможливо скасувати.',

    // Toasts
    'created' => 'Посилання успішно створено.',
    'updated' => 'Посилання успішно оновлено.',
    'deleted' => 'Посилання успішно видалено.',
    'reordered' => 'Порядок посилань успішно змінено.',
    'error_load' => 'Не вдалося завантажити посилання.',
    'error_save' => 'Не вдалося зберегти посилання.',
    'error_delete' => 'Не вдалося видалити посилання.',
    'error_reorder' => 'Не вдалося змінити порядок посилань.',
];
