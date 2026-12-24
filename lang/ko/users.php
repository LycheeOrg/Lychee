<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Users page
    |--------------------------------------------------------------------------
    */
    'title' => '사용자',
    'description' => '여기에서 Lychee 설치의 사용자를 관리할 수 있습니다. 사용자를 만들고 편집하고 삭제할 수 있습니다.',
    'create' => '새 사용자 만들기',
    'username' => '사용자 이름',
    'password' => '비밀번호',
    'legend' => '범례',
    'upload_rights' => '선택하면 사용자가 콘텐츠를 업로드할 수 있습니다.',
    'edit_rights' => '선택하면 사용자가 자신의 프로필(사용자 이름, 비밀번호)을 수정할 수 있습니다.',
    'share_rights' => '선택하면 사용자가 자신의 앨범을 다른 사용자와 공유하고 공개할 수 있습니다.',
    'content_rights' => '선택하면 사용자가 자신의 콘텐츠를 편집, 이동, 삭제할 수 있습니다.',
    'mcp_rights' => '선택하면 사용자가 MCP 서버를 통해 AI 어시스턴트를 연결할 수 있습니다.',
    'upload_trust_level' => '업로드 신뢰 수준 — 업로드가 바로 공개되는지 정합니다.',
    'quota' => '설정하면 사용자에게 사진 저장 공간 할당량(kB)이 적용됩니다.',
    'user_deleted' => '사용자를 삭제했습니다',
    'user_created' => '사용자를 만들었습니다',
    'user_updated' => '사용자를 업데이트했습니다',
    'change_saved' => '변경 사항을 저장했습니다!',
    'confirm_delete' => [
        'header' => '사용자 삭제',
        'message' => '":username" 사용자를 삭제할까요? 이 사용자의 앨범과 사진은 회원님에게 이전됩니다. 이 작업은 되돌릴 수 없습니다.',
    ],
    'create_edit' => [
        'server_path' => '서버 가져오기 경로',
        'server_path_hint' => '비워 두면 서버에서 가져오기를 사용하지 않습니다. "/"는 서버 전체입니다. 그 밖에는 이 폴더와 그 하위 폴더만 해당합니다.',
        'upload_rights' => '사용자가 콘텐츠를 업로드할 수 있습니다.',
        'edit_rights' => '사용자가 자신의 프로필(사용자 이름, 비밀번호)을 수정할 수 있습니다.',
        'share_rights' => '사용자가 자신의 앨범을 공유할 수 있습니다.',
        'content_rights' => '사용자가 자신의 콘텐츠를 편집, 이동, 삭제할 수 있습니다.',
        'mcp_rights' => '사용자가 MCP 서버(AI 어시스턴트)를 사용할 수 있습니다.',
        'admin_rights' => '사용자에게 관리자 권한이 있습니다.',
        'upload_trust_level' => '업로드 신뢰 수준',
        'upload_trust_level_check' => '확인 – 업로드는 관리자 승인을 받은 뒤 공개됩니다.',
        'upload_trust_level_monitor' => '모니터링 – 콘텐츠 문제로 신고되지 않는 한 업로드가 공개됩니다.',
        'upload_trust_level_trust_but_verify' => '신뢰하되 확인 – 업로드는 공개되며, 검토 대상 결과는 자동 승인되고 차단 대상 결과는 설정할 수 있습니다.',
        'upload_trust_level_trusted' => '신뢰 – 업로드가 바로 공개됩니다.',
        'trust_level_options' => [
            'trusted' => '신뢰',
            'trust_but_verify' => '신뢰하되 확인',
            'monitor' => '모니터링',
            'check' => '확인',
        ],
        'quota' => '사용자에게 할당량 제한이 있습니다.',
        'quota_kb' => '할당량(kB, 0이면 기본값)',
        'note' => '관리자 메모(공개되지 않음)',
        'create' => '만들기',
        'edit' => '편집',
    ],
    'invite' => [
        'button' => '사용자 초대',
        'links_are_not_revokable' => '초대 링크는 취소할 수 없습니다.',
        'link_is_valid_x_days' => '이 링크는 %d일 동안 유효합니다.',
    ],
    'line' => [
        'owner' => '소유자',
        'admin' => '관리자',
        'edit' => '편집',
        'delete' => '삭제',
    ],
];
