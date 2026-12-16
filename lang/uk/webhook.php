<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

return [
    /*
    |--------------------------------------------------------------------------
    | Webhook admin page
    |--------------------------------------------------------------------------
    */

    'title' => 'Вебхуки',
    'description' => 'Налаштуйте вихідні вебхуки, які спрацьовують під час додавання, переміщення або видалення фото.',

    // Empty state
    'no_webhooks' => 'Вебхуків ще не налаштовано.',
    'create_first' => 'Створіть свій перший вебхук',

    // Table columns
    'col_name' => 'Назва',
    'col_event' => 'Подія',
    'col_method' => 'Метод',
    'col_url' => 'URL',
    'col_format' => 'Формат',
    'col_enabled' => 'Увімкнено',
    'col_actions' => 'Дії',

    // Event labels
    'event_photo_add' => 'Фото додано',
    'event_photo_move' => 'Фото переміщено',
    'event_photo_delete' => 'Фото видалено',

    // Payload format labels
    'format_json' => 'JSON',
    'format_query_string' => 'Рядок запиту',

    // Buttons
    'create' => 'Створити вебхук',
    'edit' => 'Редагувати',
    'delete' => 'Видалити',
    'cancel' => 'Скасувати',
    'save' => 'Зберегти',

    // Form fields
    'field_name' => 'Назва',
    'field_name_placeholder' => 'напр. Мій вебхук',
    'field_event' => 'Подія',
    'field_method' => 'HTTP-метод',
    'field_url' => 'URL',
    'field_url_placeholder' => 'https://example.com/hook',
    'field_format' => 'Формат даних',
    'field_enabled' => 'Увімкнено',
    'field_secret' => 'Секрет',
    'field_secret_placeholder' => 'Залиште порожнім, щоб зберегти наявний секрет',
    'field_secret_header' => 'Заголовок секрету',
    'field_secret_header_placeholder' => 'X-Webhook-Secret',
    'field_send_photo_id' => 'Надсилати ID фото',
    'field_send_album_id' => 'Надсилати ID альбому',
    'field_send_title' => 'Надсилати назву',
    'field_send_size_variants' => 'Надсилати варіанти розмірів',

    // Modal titles
    'modal_create_title' => 'Створити вебхук',
    'modal_edit_title' => 'Редагувати вебхук',

    // Delete confirmation
    'confirm_delete_header' => 'Видалити вебхук',
    'confirm_delete_message' => 'Ви впевнені, що хочете видалити вебхук «:name»? Цю дію неможливо скасувати.',
    'delete_warning' => 'Цю дію неможливо скасувати.',

    // Toasts
    'created' => 'Вебхук успішно створено.',
    'updated' => 'Вебхук успішно оновлено.',
    'deleted' => 'Вебхук успішно видалено.',
    'error_load' => 'Не вдалося завантажити вебхуки.',
    'error_save' => 'Не вдалося зберегти вебхук.',
    'error_delete' => 'Не вдалося видалити вебхук.',

    // Secret badge
    'has_secret' => 'Секрет задано',
    'no_secret' => 'Без секрету',
];
