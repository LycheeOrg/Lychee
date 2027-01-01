<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

return [
    'preview' => [
        'title' => 'Попередній перегляд водяного знака',
        'se_required' => 'Для модуля водяного знака потрібно ввімкнути Lychee Supporter Edition (SE) або SE Preview.',

        'section_settings' => 'Налаштування водяного знака',
        'section_preview' => 'Попередній перегляд наживо',
        'disclaimer' => 'Цей попередній перегляд дає уявлення про те, як виглядатиме водяний знак. Остаточний результат на ваших фото може дещо відрізнятися.',

        'watermark_photo_id' => 'ID зображення водяного знака',
        'watermark_photo_id_placeholder' => 'ID фото з 24 символів',
        'watermark_photo_id_hint' => 'ID фото зображення, що використовується як водяний знак. Відкрийте фото та скопіюйте останні 24 символи з URL.',
        'watermark_photo_id_dark' => 'Dark Watermark Image ID',
        'watermark_photo_id_dark_hint' => 'Photo ID of the dark version of the watermark, with the same aspect ratio. Used on photos that are bright under the watermark.',

        'preview_photo_id' => 'ID фонового фото',
        'preview_photo_id_placeholder' => 'ID фото з 24 символів',
        'preview_photo_id_hint' => 'Введіть ID фото, яке буде фоном для попереднього перегляду.',
        'tone' => 'Watermark in preview',
        'tone_options' => [
            'auto' => 'Automatic',
            'light' => 'Light',
            'dark' => 'Dark',
        ],
        'brightness_dark' => 'Brightness under the watermark: :value % (threshold :threshold %) → dark watermark',
        'brightness_light' => 'Brightness under the watermark: :value % (threshold :threshold %) → light watermark',
        'brightness_unavailable' => 'Brightness not available in the browser for this photo: Automatic uses the light watermark.',

        'size' => 'Розмір (:value%)',
        'opacity' => 'Непрозорість (:value%)',
        'position' => 'Положення',
        'position_options' => [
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

        'section_shift' => 'Зсув / відступ',
        'shift_type' => 'Одиниця зсуву',
        'shift_type_options' => [
            'relative' => 'Відносний (%)',
            'absolute' => 'Абсолютний (px)',
        ],
        'shift_type_hint' => 'Відносний зсув — це відсоток від розміру зображення; абсолютний — фіксована кількість пікселів.',
        'shift_mode_use_slider' => 'Використовувати повзунок',
        'shift_mode_use_classic' => 'Використовувати числове поле',
        'shift_x' => 'Горизонтальний зсув (:value)',
        'shift_x_direction_options' => [
            'left' => 'Ліворуч',
            'right' => 'Праворуч',
        ],
        'shift_y' => 'Вертикальний зсув (:value)',
        'shift_y_direction_options' => [
            'up' => 'Угору',
            'down' => 'Униз',
        ],
        'reset_to_zero' => 'Скинути до 0',

        'load' => 'Завантажити',
        'save' => 'Зберегти налаштування',
        'saved' => 'Налаштування водяного знака збережено.',
        'save_error' => 'Не вдалося зберегти налаштування водяного знака.',
        'save_requires_se' => 'Для збереження налаштувань водяного знака потрібна повна ліцензія Supporter Edition (SE). SE Preview дозволяє лише попередньо переглянути ефект.',

        'no_watermark_image' => 'Зображення водяного знака не налаштовано. Введіть ID фото водяного знака та натисніть «Завантажити» для попереднього перегляду.',
        'no_preview_photo' => 'Введіть вище ID фонового фото, щоб попередньо переглянути накладання водяного знака.',
        'photo_load_error' => 'Не вдалося завантажити фото. Переконайтеся, що ID правильний і у вас є до нього доступ.',
        'watermark_load_error' => 'Не вдалося завантажити зображення водяного знака. Переконайтеся, що ID фото правильний.',
    ],
];
