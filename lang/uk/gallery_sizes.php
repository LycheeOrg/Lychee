<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

return [
    /*
    |--------------------------------------------------------------------------
    | Gallery sizes: preview page and live drawer (Feature 110)
    |--------------------------------------------------------------------------
    */

    'title' => 'Розміри галереї',
    'live_title' => 'Розміри галереї (наживо)',
    'live_hint' => 'Зміни застосовуються до галереї за цією панеллю. Закриття без збереження скасовує їх.',
    'spotlight_action' => 'Налаштувати розміри галереї (наживо)',
    'not_allowed' => 'Лише адміністратори можуть змінювати розміри галереї.',

    'section_albums' => 'Альбоми',
    'section_photos' => 'Фото',
    'section_placeholders' => 'Заповнювачі',

    'album_min_width' => 'Мінімальна ширина плитки',
    'album_aspect_ratio' => 'Співвідношення сторін',
    'albums_per_row_mobile' => 'У рядку на телефонах',
    'layout' => 'Макет',
    'layouts' => [
        'justified' => 'Вирівняний',
        'masonry' => 'Мозаїка',
        'square' => 'Квадрати',
        'grid' => 'Сітка',
    ],
    'gap' => 'Проміжок',
    'justified_row_height' => 'Висота рядка (вирівняний)',
    'masonry_column_width' => 'Ширина стовпця (мозаїка)',
    'grid_column_width' => 'Ширина стовпця (сітка)',
    'square_column_width' => 'Ширина стовпця (квадрати)',
    'px' => ':value px',

    'album_count' => 'Альбоми',
    'photo_count' => 'Фото',
    'shuffle' => 'Перемішати',
    'album_title' => 'Альбом :n',

    'width' => 'Ширина',
    'presets' => [
        'phone' => 'Телефон',
        'tablet' => 'Планшет',
        'laptop' => 'Ноутбук',
        'desktop' => 'Комп’ютер',
        'wide' => 'Широкий',
        'window' => 'Це вікно',
    ],
    'shown_at' => ':width px · показано в масштабі :scale %',
    'summary' => 'Альбомів у рядку: :albums · рядків фото: :rows',

    'unsaved' => 'Незбережені зміни',
    'save' => 'Зберегти',
    'revert' => 'Повернути',
    'close' => 'Закрити',
    'saved' => 'Розміри галереї збережено',
    'save_error' => 'Не вдалося зберегти розміри галереї',
    'load_error' => 'Не вдалося завантажити налаштування',
    'reset_hint' => 'Двічі клацніть, щоб відновити збережене значення',
    'live_empty' => 'Ніщо на цій сторінці не використовує ці розміри.',
];
