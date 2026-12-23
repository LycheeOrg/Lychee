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

    'title' => '갤러리 크기',
    'live_title' => '갤러리 크기(실시간)',
    'live_hint' => '변경 사항은 이 패널 뒤의 갤러리에 바로 적용됩니다. 저장하지 않고 닫으면 변경 사항이 취소됩니다.',
    'spotlight_action' => '갤러리 크기 조정(실시간)',
    'not_allowed' => '관리자만 갤러리 크기를 변경할 수 있습니다.',

    'section_albums' => '앨범',
    'section_photos' => '사진',
    'section_placeholders' => '자리표시 이미지',

    'album_min_width' => '타일 최소 너비',
    'album_aspect_ratio' => '가로세로 비율',
    'albums_per_row_mobile' => '휴대폰에서 한 줄당 개수',
    'layout' => '레이아웃',
    'layouts' => [
        'justified' => '양쪽 맞춤',
        'masonry' => '메이슨리',
        'square' => '정사각형',
        'grid' => '그리드',
    ],
    'gap' => '간격',
    'justified_row_height' => '행 높이(양쪽 맞춤)',
    'masonry_column_width' => '열 너비(메이슨리)',
    'grid_column_width' => '열 너비(그리드)',
    'square_column_width' => '열 너비(정사각형)',
    'px' => ':value px',

    'album_count' => '앨범',
    'photo_count' => '사진',
    'shuffle' => '섞기',
    'album_title' => '앨범 :n',

    'width' => '너비',
    'presets' => [
        'phone' => '휴대폰',
        'tablet' => '태블릿',
        'laptop' => '노트북',
        'desktop' => '데스크톱',
        'wide' => '와이드',
        'window' => '현재 창',
    ],
    'shown_at' => ':width px · :scale % 크기로 표시',
    'summary' => '한 줄에 앨범 :albums개 · 사진 :rows줄',

    'unsaved' => '저장하지 않은 변경 사항',
    'save' => '저장',
    'revert' => '되돌리기',
    'close' => '닫기',
    'saved' => '갤러리 크기를 저장했습니다',
    'save_error' => '갤러리 크기를 저장하지 못했습니다',
    'load_error' => '설정을 불러오지 못했습니다',
    'reset_hint' => '두 번 클릭하면 저장된 값으로 되돌립니다',
    'live_empty' => '이 페이지에는 이 크기를 사용하는 항목이 없습니다.',
];
