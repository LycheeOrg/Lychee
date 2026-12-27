<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Settings page
    |--------------------------------------------------------------------------
    */
    'title' => '설정',
    'small_screen' => '이 페이지를 더 편하게 사용하려면<br />더 큰 화면을 사용하시기 바랍니다.',
    'tabs' => [
        'basic' => '기본',
        'all_settings' => '모든 설정',
    ],
    'toasts' => [
        'change_saved' => '변경 사항을 저장했습니다!',
        'details' => '요청에 따라 설정을 변경했습니다',
        'error' => '오류!',
        'error_load_css' => 'dist/user.css를 불러올 수 없습니다',
        'error_load_js' => 'dist/custom.js를 불러올 수 없습니다',
        'error_save_css' => 'CSS를 저장할 수 없습니다',
        'error_save_js' => 'JS를 저장할 수 없습니다',
        'thank_you' => '후원해 주셔서 감사합니다.',
        'reload' => '모든 기능을 사용하려면 페이지를 새로 고치세요.',
    ],
    'system' => [
        'header' => '시스템',
        'use_dark_mode' => 'Lychee에 다크 모드 사용',
        'language' => 'Lychee에서 사용할 언어',
        'nsfw_album_visibility' => '민감한 앨범을 기본적으로 표시합니다.',
        'nsfw_album_explanation' => '앨범이 공개 상태이면 여전히 접근할 수 있으며 보기에서만 숨겨지고, <b><kbd>H</kbd> 키를 누르면 표시할 수 있습니다</b>.',
        'cache_enabled' => '응답 캐시 사용',
        'cache_enabled_details' => 'Lychee의 응답 시간이 크게 빨라집니다.<br> <i class="pi pi-exclamation-triangle text-warning-600 mr-2"></i>비밀번호로 보호된 앨범을 사용한다면 이 옵션을 사용하지 않아야 합니다.',
    ],
    'lychee_se' => [
        'header' => 'Lychee <span class="text-primary-emphasis">SE</span>',
        'call4action' => '독점 기능을 이용하고 Lychee 개발을 후원하세요. <a href="https://lycheeorg.dev/get-supporter-edition/" class="text-primary-500 underline">SE 에디션</a>을 잠금 해제하세요.',
        'preview' => 'Lychee SE 기능 미리 보기 사용',
        'hide_call4action' => '이 Lychee SE 등록 양식을 숨깁니다. 지금의 Lychee로 만족합니다. :)',
        'hide_warning' => '사용하면 라이선스 키는 위의 더 보기 탭에서만 등록할 수 있습니다. 변경 사항은 페이지를 새로 고칠 때 적용됩니다.',
    ],
    'dropbox' => [
        'header' => 'Dropbox',
        'instruction' => 'Dropbox에서 사진을 가져오려면 Dropbox 웹사이트에서 발급받은 유효한 drop-ins 앱 키가 필요합니다.',
        'api_key' => 'Dropbox API 키',
        'set_key' => 'Dropbox 키 설정',
    ],
    'gallery' => [
        'header' => '갤러리',
        'photo_order_column' => '사진 정렬에 사용할 기본 열',
        'photo_order_direction' => '사진 정렬에 사용할 기본 순서',
        'album_order_column' => '앨범 정렬에 사용할 기본 열',
        'album_order_direction' => '앨범 정렬에 사용할 기본 순서',
        'aspect_ratio' => '앨범 썸네일의 기본 가로세로 비율',
        'photo_layout' => '사진 레이아웃',
        'album_decoration' => '앨범 표지에 장식 표시(하위 앨범 수 및/또는 사진 수)',
        'album_decoration_direction' => '앨범 장식을 가로 또는 세로로 정렬',
        'photo_overlay' => '기본 이미지 오버레이 정보',
        'album_date_scrubber_enabled' => '앨범 보기에 날짜 스크러버 표시',
        'rounded_corners_enabled' => '사진 및 앨범 썸네일의 모서리를 둥글게 표시',
        'album_border_enabled' => '사진 및 앨범 썸네일 둘레에 테두리 표시',
        'photo_ken_burns_on_hover_enabled' => '사진에 마우스를 올리면 켄 번스 효과 사용',
        'photo_ken_burns_on_hover_scale' => '켄 번스 호버 확대 정도(%)',
        'photo_ken_burns_on_hover_duration' => '켄 번스 호버 확대 시간(초)',
        'license_default' => '앨범에 사용할 기본 라이선스',
        'license_help' => '선택하는 데 도움이 필요하신가요?',
    ],
    'geolocation' => [
        'header' => '위치 정보',
        'map_display' => 'GPS 좌표가 있으면 지도 표시',
        'map_display_public' => '익명 사용자의 지도 접근 허용',
        'map_provider' => '지도 제공자 지정',
        'map_include_subalbums' => '지도에 하위 앨범의 사진 포함',
        'location_decoding' => 'GPS 위치 디코딩 사용',
        'location_show' => 'GPS 좌표에서 추출한 위치 표시',
        'location_show_public' => '익명 사용자가 GPS 좌표에서 추출한 위치에 접근 가능',
        'gps_coordinate_display' => 'GPS 좌표 표시',
        'gps_coordinate_display_public' => '익명 사용자의 GPS 좌표 접근 허용',
    ],
    'cssjs' => [
        'header' => '사용자 지정 CSS & Js',
        'change_css' => 'CSS 변경',
        'change_js' => 'JS 변경',
    ],
    'all' => [
        'old_setting_style' => '이전 설정 스타일',
        'expert_settings' => '전문가 모드',
        'change_detected' => '일부 설정이 변경되었습니다.',
        'save' => '저장',
        'back_to_settings' => '그룹별 설정으로 돌아가기',
        'reset_tooltip' => '클릭하면 초기화됩니다!',
        'version_warning' => '이 값은 수정하지 않을 것을 강력히 권장합니다.',
    ],
    'tool_option' => [
        'disabled' => '사용 안 함',
        'enabled' => '사용',
        'discover' => '자동 감지',
    ],
    'groups' => [
        'general' => '일반',
        'system' => '시스템',
        'modules' => '모듈',
        'advanced' => '고급',
    ],
    'config' => [
        'use_admin_dashboard' => [
            'label' => '관리자 대시보드 사용',
            'help' => '중첩된 관리자 하위 메뉴를 새 관리자 대시보드 페이지로 가는 링크 하나로 바꿉니다.',
        ],
    ],
    'password_field' => [
        'set' => '설정',
        'not_set' => '설정 안 됨',
        'placeholder' => '새 비밀번호',
        'clear' => '지우기',
    ],
    'search' => [
        'placeholder' => 'Search settings…',
        'no_results' => 'No setting matches your search.',
    ],
];
