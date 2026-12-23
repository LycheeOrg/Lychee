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

    'title' => '랜딩 페이지',
    'tab_settings' => '설정',
    'tab_links' => '링크',
    'tab_featured' => '추천 항목',

    'section_layout' => '레이아웃 및 구조',
    'section_hero' => '히어로',
    'section_background_landscape' => '배경 (가로)',
    'section_background_portrait' => '배경 (세로)',
    'section_cta_position' => '행동 유도 버튼 위치',
    'section_login_position' => '로그인 패널',
    'section_meridian' => 'Meridian 레일',
    'section_content' => '콘텐츠',

    'field_layout' => '레이아웃',
    'field_intro_screen_enabled' => '인트로 시작 화면',
    'field_hero_text_position' => '히어로 텍스트 위치',
    'field_hero_text_color' => '히어로 텍스트 색상',
    'field_hero_text_opacity' => '히어로 텍스트 불투명도',
    'field_animation_preset' => '애니메이션 프리셋',
    'field_backdrop_opacity' => '배경 불투명도 (:value%)',
    'field_cta_text' => '텍스트',
    'field_cta_text_placeholder' => '비워 두면 레이아웃 기본값을 사용합니다',
    'field_about_enabled' => '소개 섹션',
    'field_about_text' => '소개 텍스트',

    'field_background_mode' => '소스',
    'background_mode_options' => [
        'static' => 'URL',
        'photo_id' => '사진 ID',
        'random' => '무작위 공개 사진',
        'latest_album_cover' => '최신 앨범 표지',
        'random_from_album' => '앨범의 무작위 사진',
    ],
    'field_background_url' => '이미지 URL',
    'field_background_url_placeholder' => 'https://…',
    'field_background_photo_id' => '사진 ID',
    'field_background_photo_id_placeholder' => '24자 사진 ID',
    'field_background_photo_id_hint' => '사용할 이미지의 사진 ID입니다. 사진을 열고 URL의 마지막 24자를 복사하세요.',
    'field_background_album_id' => '앨범 ID',
    'field_background_album_id_placeholder' => '24자 앨범 ID',
    'background_load_error' => '사진을 불러올 수 없습니다. ID가 올바른지, 해당 사진에 접근 권한이 있는지 확인하세요.',
    'background_mode_hint' => [
        'random' => '페이지를 불러올 때마다 무작위 공개 사진을 고릅니다.',
        'latest_album_cover' => '가장 최근에 게시된 공개 앨범의 표지를 사용합니다.',
        'random_from_album' => '페이지를 불러올 때마다 이 앨범에서 무작위 사진을 고릅니다. 미리 보기는 저장한 뒤에만 업데이트됩니다.',
    ],

    'preview_orientation_landscape' => '가로 배경 미리 보기',
    'preview_orientation_portrait' => '세로 배경 미리 보기',

    'field_cta_position' => '위치',
    'cta_position_options' => [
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
    'field_cta_shift_type' => '이동 단위',
    'cta_shift_type_options' => [
        'relative' => '상대값 (%)',
        'absolute' => '절대값 (px)',
    ],
    'cta_shift_type_hint' => '상대 이동은 뷰포트 크기에 대한 백분율이고, 절대 이동은 고정된 픽셀 수입니다.',
    'field_cta_shift_x' => '가로 이동 (:value)',
    'cta_shift_x_direction_options' => [
        'left' => '왼쪽',
        'right' => '오른쪽',
    ],
    'field_cta_shift_y' => '세로 이동 (:value)',
    'cta_shift_y_direction_options' => [
        'up' => '위',
        'down' => '아래',
    ],
    'reset_to_zero' => '0으로 재설정',

    'field_login_position' => '위치',
    'login_position_options' => [
        'side' => '측면',
        'center' => '가운데',
    ],
    'field_login_position_hint' => '좁은 화면에서는 이 설정과 관계없이 로그인 패널이 항상 히어로 아래 가운데에 표시됩니다. 애니메이션 프리셋이 "Slide reveal" 또는 "Parallax scroll"이면 읽는 방향 쪽 가장자리에서 밀려 들어옵니다.',

    'field_meridian_explore_offset' => '탐색 레이블 높이 (:value%)',
    'field_meridian_contact_offset' => '연락처 레이블 높이 (:value%)',
    'field_meridian_offset_hint' => '전체 높이 레일에서 각 레이블이 놓이는 세로 위치입니다. 0%는 맨 위, 100%는 맨 아래입니다.',
    'field_meridian_explore_line_position' => '탐색 레일 위치 (:value%)',
    'field_meridian_contact_line_position' => '연락처 레일 위치 (:value%)',
    'field_meridian_line_position_hint' => '각 레일이 왼쪽 가장자리에서 떨어진 위치입니다. 0%는 왼쪽 가장자리, 100%는 오른쪽 가장자리입니다. 연락처 레일이 꺼져 있으면 탐색 레일은 항상 가운데에 배치됩니다.',

    'preview_title' => '실시간 미리 보기',
    'preview_hint' => '편집하는 즉시 반영됩니다. 저장을 누르기 전에는 아무것도 저장되지 않습니다.',
    'flat_list_hint' => '이 설정은 일반 설정 목록에서도 편집할 수 있습니다.',

    'save' => '저장',
    'saved' => '랜딩 페이지 설정을 저장했습니다.',
    'save_error' => '랜딩 페이지 설정을 저장하지 못했습니다.',

    'se_required' => '이 레이아웃/프리셋을 사용하려면 Lychee SE가 필요합니다.',
];
