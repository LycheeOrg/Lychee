<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

return [
    'preview' => [
        'title' => '워터마크 미리 보기',
        'se_required' => '워터마크 모듈을 사용하려면 Lychee Supporter Edition(SE) 또는 SE 미리 보기를 사용해야 합니다.',

        'section_settings' => '워터마크 설정',
        'section_preview' => '실시간 미리 보기',
        'disclaimer' => '이 미리 보기로 워터마크가 어떻게 보일지 짐작할 수 있습니다. 실제 사진에 적용된 최종 결과는 조금 다를 수 있습니다.',

        'watermark_photo_id' => '워터마크 이미지 ID',
        'watermark_photo_id_placeholder' => '24자리 사진 ID',
        'watermark_photo_id_hint' => '워터마크로 사용할 이미지의 사진 ID입니다. 사진을 열고 URL의 마지막 24자를 복사하세요.',
        'watermark_photo_id_dark' => 'Dark Watermark Image ID',
        'watermark_photo_id_dark_hint' => 'Photo ID of the dark version of the watermark, with the same aspect ratio. Used on photos that are bright under the watermark.',

        'preview_photo_id' => '배경 사진 ID',
        'preview_photo_id_placeholder' => '24자리 사진 ID',
        'preview_photo_id_hint' => '미리 보기 배경으로 사용할 사진 ID를 입력하세요.',
        'tone' => 'Watermark in preview',
        'tone_options' => [
            'auto' => 'Automatic',
            'light' => 'Light',
            'dark' => 'Dark',
        ],
        'brightness_dark' => 'Brightness under the watermark: :value % (threshold :threshold %) → dark watermark',
        'brightness_light' => 'Brightness under the watermark: :value % (threshold :threshold %) → light watermark',
        'brightness_unavailable' => 'Brightness not available in the browser for this photo: Automatic uses the light watermark.',

        'size' => '크기 (:value%)',
        'opacity' => '불투명도 (:value%)',
        'position' => '위치',
        'position_options' => [
            'top-left' => '왼쪽 위',
            'top' => '가운데 위',
            'top-right' => '오른쪽 위',
            'left' => '왼쪽 가운데',
            'center' => '가운데',
            'right' => '오른쪽 가운데',
            'bottom-left' => '왼쪽 아래',
            'bottom' => '가운데 아래',
            'bottom-right' => '오른쪽 아래',
        ],

        'section_shift' => '이동 / 오프셋',
        'shift_type' => '이동 단위',
        'shift_type_options' => [
            'relative' => '상대값 (%)',
            'absolute' => '절대값 (px)',
        ],
        'shift_type_hint' => '상대 이동은 이미지 크기에 대한 백분율이고, 절대 이동은 고정된 픽셀 수입니다.',
        'shift_mode_use_slider' => '슬라이더 사용',
        'shift_mode_use_classic' => '숫자 입력 사용',
        'shift_x' => '가로 이동 (:value)',
        'shift_x_direction_options' => [
            'left' => '왼쪽',
            'right' => '오른쪽',
        ],
        'shift_y' => '세로 이동 (:value)',
        'shift_y_direction_options' => [
            'up' => '위',
            'down' => '아래',
        ],
        'reset_to_zero' => '0으로 초기화',

        'load' => '불러오기',
        'save' => '설정 저장',
        'saved' => '워터마크 설정을 저장했습니다.',
        'save_error' => '워터마크 설정을 저장하지 못했습니다.',
        'save_requires_se' => '워터마크 설정을 저장하려면 정식 Supporter Edition(SE) 라이선스가 필요합니다. SE 미리 보기에서는 효과를 미리 보는 것만 가능합니다.',

        'no_watermark_image' => '워터마크 이미지가 설정되지 않았습니다. 워터마크 사진 ID를 입력하고 "불러오기"를 클릭해 미리 보세요.',
        'no_preview_photo' => '워터마크 오버레이를 미리 보려면 위에 배경 사진 ID를 입력하세요.',
        'photo_load_error' => '사진을 불러올 수 없습니다. ID가 올바르고 해당 사진에 접근 권한이 있는지 확인하세요.',
        'watermark_load_error' => '워터마크 이미지를 불러올 수 없습니다. 사진 ID가 올바른지 확인하세요.',
    ],
];
