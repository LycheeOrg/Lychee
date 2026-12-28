<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

return [
    'preview' => [
        'title' => 'Предпросмотр водяного знака',
        'se_required' => 'Для модуля водяных знаков требуется включённая Lychee Supporter Edition (SE) или предпросмотр SE.',

        'section_settings' => 'Настройки водяного знака',
        'section_preview' => 'Живой предпросмотр',
        'disclaimer' => 'Этот предпросмотр даёт представление о том, как будет выглядеть водяной знак. Итоговый результат на ваших фотографиях может немного отличаться.',

        'watermark_photo_id' => 'ID изображения водяного знака',
        'watermark_photo_id_placeholder' => 'ID фотографии из 24 символов',
        'watermark_photo_id_hint' => 'ID фотографии, используемой как водяной знак. Откройте фотографию и скопируйте последние 24 символа из URL.',
        'watermark_photo_id_dark' => 'Dark Watermark Image ID',
        'watermark_photo_id_dark_hint' => 'Photo ID of the dark version of the watermark, with the same aspect ratio. Used on photos that are bright under the watermark.',

        'preview_photo_id' => 'ID фоновой фотографии',
        'preview_photo_id_placeholder' => 'ID фотографии из 24 символов',
        'preview_photo_id_hint' => 'Введите ID фотографии, которая будет фоном для предпросмотра.',
        'tone' => 'Watermark in preview',
        'tone_options' => [
            'auto' => 'Automatic',
            'light' => 'Light',
            'dark' => 'Dark',
        ],
        'brightness_dark' => 'Brightness under the watermark: :value % (threshold :threshold %) → dark watermark',
        'brightness_light' => 'Brightness under the watermark: :value % (threshold :threshold %) → light watermark',
        'brightness_unavailable' => 'Brightness not available in the browser for this photo: Automatic uses the light watermark.',

        'size' => 'Размер (:value%)',
        'opacity' => 'Непрозрачность (:value%)',
        'position' => 'Положение',
        'position_options' => [
            'top-left' => 'Вверху слева',
            'top' => 'Вверху по центру',
            'top-right' => 'Вверху справа',
            'left' => 'Посередине слева',
            'center' => 'По центру',
            'right' => 'Посередине справа',
            'bottom-left' => 'Внизу слева',
            'bottom' => 'Внизу по центру',
            'bottom-right' => 'Внизу справа',
        ],

        'section_shift' => 'Сдвиг / смещение',
        'shift_type' => 'Единица сдвига',
        'shift_type_options' => [
            'relative' => 'Относительный (%)',
            'absolute' => 'Абсолютный (px)',
        ],
        'shift_type_hint' => 'Относительный сдвиг задаётся в процентах от размера изображения, абсолютный — фиксированным числом пикселей.',
        'shift_mode_use_slider' => 'Использовать ползунок',
        'shift_mode_use_classic' => 'Использовать числовое поле',
        'shift_x' => 'Горизонтальный сдвиг (:value)',
        'shift_x_direction_options' => [
            'left' => 'Влево',
            'right' => 'Вправо',
        ],
        'shift_y' => 'Вертикальный сдвиг (:value)',
        'shift_y_direction_options' => [
            'up' => 'Вверх',
            'down' => 'Вниз',
        ],
        'reset_to_zero' => 'Сбросить до 0',

        'load' => 'Загрузить',
        'save' => 'Сохранить настройки',
        'saved' => 'Настройки водяного знака сохранены.',
        'save_error' => 'Не удалось сохранить настройки водяного знака.',
        'save_requires_se' => 'Для сохранения настроек водяного знака требуется полная лицензия Supporter Edition (SE). Предпросмотр SE позволяет только просматривать эффект.',

        'no_watermark_image' => 'Изображение водяного знака не настроено. Введите ID фотографии водяного знака и нажмите "Загрузить" для предпросмотра.',
        'no_preview_photo' => 'Введите выше ID фоновой фотографии для предпросмотра наложения водяного знака.',
        'photo_load_error' => 'Не удалось загрузить фотографию. Убедитесь, что ID указан верно и у вас есть к ней доступ.',
        'watermark_load_error' => 'Не удалось загрузить изображение водяного знака. Убедитесь, что ID фотографии указан верно.',
    ],
];
