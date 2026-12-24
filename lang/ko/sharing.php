<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Sharing page
    |--------------------------------------------------------------------------
    */
    'title' => '공유',
    'info' => '이 페이지에서는 앨범에 연결된 공유 권한을 한눈에 보고 편집할 수 있습니다.',
    'album_title' => '앨범 제목',
    'username' => '사용자 이름',
    'no_data' => '공유 목록이 비어 있습니다.',
    'filter_placeholder' => '앨범 제목으로 검색...',
    'hide_empty' => '공유되지 않은 앨범 숨기기',
    'screen_too_small' => '이 페이지는 더 큰 화면이 필요합니다.',
    'share' => '공유',
    'add_new_access_permission' => '새 접근 권한 추가',
    'permission_deleted' => '권한을 삭제했습니다!',
    'permission_created' => '권한을 만들었습니다!',
    'permission_edited' => '권한을 업데이트했습니다',
    'propagate' => '전파',
    'propagate_help' => '현재 접근 권한을 모든 하위 항목에 전파합니다<br>(하위 앨범과 그 하위 앨범 등)',
    'propagate_default' => '기본적으로 기존 권한(앨범-사용자)은<br>업데이트되고 없는 권한은 추가됩니다.<br>이 목록에 없는 다른 권한은 그대로 유지됩니다.',
    'propagate_overwrite' => '기존 권한을 업데이트하는 대신 덮어씁니다.<br>이 목록에 없는 권한도 모두 제거됩니다.',
    'propagate_warning' => '이 작업은 되돌릴 수 없습니다.',
    'permission_overwritten' => '전파했습니다! 권한을 덮어썼습니다!',
    'permission_updated' => '전파했습니다! 권한을 업데이트했습니다!',
    'bluk_share' => '일괄 공유',
    'bulk_share_instr' => '공유할 앨범과 사용자를 여러 개 선택하세요.',
    'albums' => '앨범',
    'users' => '사용자',
    'no_users' => '선택할 수 있는 사용자가 없습니다.',
    'no_albums' => '선택할 수 있는 앨범이 없습니다.',
    'grants' => [
        'read' => '읽기 권한 부여',
        'original' => '원본 사진 접근 권한 부여',
        'download' => '다운로드 권한 부여',
        'upload' => '업로드 권한 부여',
        'edit' => '편집 권한 부여',
        'move' => '이동, 복사, 병합 권한 부여',
        'highlight' => '강조 표시 권한 부여',
        'cull' => '선택, 제외, 색상 라벨 권한 부여',
        'delete' => '삭제 권한 부여',
    ],
];
