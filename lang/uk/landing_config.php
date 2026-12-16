<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

return [
    /*
    |--------------------------------------------------------------------------
    | Landing page configuration (admin page shell)
    |--------------------------------------------------------------------------
    */

    'title' => 'Головна сторінка',
    'tab_settings' => 'Налаштування',
    'tab_links' => 'Посилання',
    'tab_featured' => 'Рекомендоване',

    'section_layout' => 'Макет і структура',
    'section_hero' => 'Головний блок',
    'section_background_landscape' => 'Фон (альбомна орієнтація)',
    'section_background_portrait' => 'Фон (портретна орієнтація)',
    'section_cta_position' => 'Положення заклику до дії',
    'section_login_position' => 'Панель входу',
    'section_meridian' => 'Рейки Meridian',
    'section_content' => 'Вміст',

    'field_layout' => 'Макет',
    'field_intro_screen_enabled' => 'Вітальний заставковий екран',
    'field_hero_text_position' => 'Положення тексту головного блоку',
    'field_hero_text_color' => 'Колір тексту головного блоку',
    'field_hero_text_opacity' => 'Непрозорість тексту головного блоку',
    'field_animation_preset' => 'Пресет анімації',
    'field_backdrop_opacity' => 'Непрозорість підкладки (:value%)',
    'field_cta_text' => 'текст',
    'field_cta_text_placeholder' => 'Залиште порожнім для типового значення макета',
    'field_about_enabled' => 'Розділ «Про мене»',
    'field_about_text' => 'Текст розділу «Про мене»',

    'field_background_mode' => 'Джерело',
    'background_mode_options' => [
        'static' => 'URL',
        'photo_id' => 'ID фото',
        'random' => 'Випадкове публічне фото',
        'latest_album_cover' => 'Обкладинка останнього альбому',
        'random_from_album' => 'Випадкове фото з альбому',
    ],
    'field_background_url' => 'URL зображення',
    'field_background_url_placeholder' => 'https://…',
    'field_background_photo_id' => 'ID фото',
    'field_background_photo_id_placeholder' => 'ID фото з 24 символів',
    'field_background_photo_id_hint' => 'ID фото зображення, яке потрібно використати. Відкрийте фото та скопіюйте останні 24 символи з URL.',
    'field_background_album_id' => 'ID альбому',
    'field_background_album_id_placeholder' => 'ID альбому з 24 символів',
    'background_load_error' => 'Не вдалося завантажити фото. Переконайтеся, що ID правильний і у вас є до нього доступ.',
    'background_mode_hint' => [
        'random' => 'Під час кожного завантаження сторінки вибирається випадкове публічне фото.',
        'latest_album_cover' => 'Використовується обкладинка останнього опублікованого публічного альбому.',
        'random_from_album' => 'Під час кожного завантаження сторінки вибирається випадкове фото з цього альбому. Попередній перегляд оновлюється лише після збереження.',
    ],

    'preview_orientation_landscape' => 'Попередній перегляд альбомного фону',
    'preview_orientation_portrait' => 'Попередній перегляд портретного фону',

    'field_cta_position' => 'Положення',
    'cta_position_options' => [
        'top-left' => 'Угорі ліворуч',
        'top' => 'Угорі по центру',
        'top-right' => 'Угорі праворуч',
        'left' => 'Посередині ліворуч',
        'center' => 'По центру',
        'right' => 'Посередині праворуч',
        'bottom-left' => 'Унизу ліворуч',
        'bottom' => 'Унизу по центру',
        'bottom-right' => 'Унизу праворуч',
    ],
    'field_cta_shift_type' => 'Одиниця зсуву',
    'cta_shift_type_options' => [
        'relative' => 'Відносний (%)',
        'absolute' => 'Абсолютний (px)',
    ],
    'cta_shift_type_hint' => 'Відносний зсув — це відсоток від розміру області перегляду; абсолютний — фіксована кількість пікселів.',
    'field_cta_shift_x' => 'Горизонтальний зсув (:value)',
    'cta_shift_x_direction_options' => [
        'left' => 'Ліворуч',
        'right' => 'Праворуч',
    ],
    'field_cta_shift_y' => 'Вертикальний зсув (:value)',
    'cta_shift_y_direction_options' => [
        'up' => 'Угору',
        'down' => 'Униз',
    ],
    'reset_to_zero' => 'Скинути до 0',

    'field_login_position' => 'Положення',
    'login_position_options' => [
        'side' => 'Збоку',
        'center' => 'По центру',
    ],
    'field_login_position_hint' => 'На вузьких екранах панель входу завжди розташована по центру під головним блоком, незалежно від цього налаштування. Вона висувається з краю за напрямком читання, якщо пресет анімації — «Slide reveal» або «Parallax scroll».',

    'field_meridian_explore_offset' => 'Висота підпису «Огляд» (:value%)',
    'field_meridian_contact_offset' => 'Висота підпису «Контакти» (:value%)',
    'field_meridian_offset_hint' => 'Як низько на кожній рейці на всю висоту розташований її підпис: 0% — угорі, 100% — унизу.',
    'field_meridian_explore_line_position' => 'Положення рейки «Огляд» (:value%)',
    'field_meridian_contact_line_position' => 'Положення рейки «Контакти» (:value%)',
    'field_meridian_line_position_hint' => 'Як далеко від лівого краю розташована кожна рейка: 0% — лівий край, 100% — правий край. Рейка «Огляд» завжди центрується, якщо рейку «Контакти» вимкнено.',

    'preview_title' => 'Попередній перегляд наживо',
    'preview_hint' => 'Оновлюється миттєво під час редагування — нічого не зберігається, доки ви не натиснете «Зберегти».',
    'flat_list_hint' => 'Ці налаштування також можна редагувати в загальному плоскому списку налаштувань.',

    'save' => 'Зберегти',
    'saved' => 'Налаштування головної сторінки збережено.',
    'save_error' => 'Не вдалося зберегти налаштування головної сторінки.',

    'se_required' => 'Для цього макета/пресету потрібен Lychee SE.',
];
