<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

return [
    'preview' => [
        'title' => 'Преглед на водния знак',
        'se_required' => 'Модулът за воден знак изисква активиран Lychee Supporter Edition (SE) или SE Preview.',

        'section_settings' => 'Настройки на водния знак',
        'section_preview' => 'Преглед на живо',
        'disclaimer' => 'Този преглед дава представа как ще изглежда водният знак. Крайният резултат върху реалните ви снимки може леко да се различава.',

        'watermark_photo_id' => 'ID на изображението за воден знак',
        'watermark_photo_id_placeholder' => '24-символно ID на снимка',
        'watermark_photo_id_hint' => 'ID на снимката, използвана като воден знак. Отворете снимка и копирайте последните 24 символа от URL адреса.',
        'watermark_photo_id_dark' => 'Dark Watermark Image ID',
        'watermark_photo_id_dark_hint' => 'Photo ID of the dark version of the watermark, with the same aspect ratio. Used on photos that are bright under the watermark.',

        'preview_photo_id' => 'ID на фоновата снимка',
        'preview_photo_id_placeholder' => '24-символно ID на снимка',
        'preview_photo_id_hint' => 'Въведете ID на снимка, която да се използва като фон за прегледа.',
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
        'opacity' => 'Непрозрачност (:value%)',
        'position' => 'Позиция',
        'position_options' => [
            'top-left' => 'Горе вляво',
            'top' => 'Горе в центъра',
            'top-right' => 'Горе вдясно',
            'left' => 'В средата вляво',
            'center' => 'Център',
            'right' => 'В средата вдясно',
            'bottom-left' => 'Долу вляво',
            'bottom' => 'Долу в центъра',
            'bottom-right' => 'Долу вдясно',
        ],

        'section_shift' => 'Изместване / отместване',
        'shift_type' => 'Единица за изместване',
        'shift_type_options' => [
            'relative' => 'Относително (%)',
            'absolute' => 'Абсолютно (px)',
        ],
        'shift_type_hint' => 'Относителното изместване е процент от размера на изображението; абсолютното е фиксиран брой пиксели.',
        'shift_mode_use_slider' => 'Използвай плъзгач',
        'shift_mode_use_classic' => 'Използвай числово поле',
        'shift_x' => 'Хоризонтално изместване (:value)',
        'shift_x_direction_options' => [
            'left' => 'Наляво',
            'right' => 'Надясно',
        ],
        'shift_y' => 'Вертикално изместване (:value)',
        'shift_y_direction_options' => [
            'up' => 'Нагоре',
            'down' => 'Надолу',
        ],
        'reset_to_zero' => 'Нулиране',

        'load' => 'Зареди',
        'save' => 'Запази настройките',
        'saved' => 'Настройките на водния знак са запазени.',
        'save_error' => 'Неуспешно запазване на настройките на водния знак.',
        'save_requires_se' => 'Запазването на настройките на водния знак изисква пълен лиценз за Supporter Edition (SE). SE Preview позволява само преглед на ефекта.',

        'no_watermark_image' => 'Няма конфигурирано изображение за воден знак. Въведете ID на снимка за воден знак и натиснете "Зареди" за преглед.',
        'no_preview_photo' => 'Въведете ID на фонова снимка по-горе, за да видите водния знак върху нея.',
        'photo_load_error' => 'Снимката не можа да бъде заредена. Уверете се, че ID е правилно и имате достъп до нея.',
        'watermark_load_error' => 'Изображението за воден знак не можа да бъде заредено. Уверете се, че ID на снимката е правилно.',
    ],
];
