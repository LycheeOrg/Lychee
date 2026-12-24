<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Fix-tree Page
    |--------------------------------------------------------------------------
    */
    'title' => '유지 관리',
    'intro' => '이 페이지에서는 앨범의 순서를 직접 바꾸고 문제를 고칠 수 있습니다.<br />수정하기 전에 Nested Set 트리 구조에 대해 먼저 읽어 보시기를 강력히 권장합니다.',
    'warning' => '여기서는 Lychee 설치를 실제로 망가뜨릴 수 있습니다. 값을 수정하는 책임은 본인에게 있습니다.',
    'help' => [
        'header' => '도움말',
        'hover' => 'ID나 제목 위에 마우스를 올리면 관련 앨범이 강조 표시됩니다.',
        'left' => '<span class="text-muted-color-emphasis font-bold">왼쪽</span>',
        'right' => '<span class="text-muted-color-emphasis font-bold">오른쪽</span>',
        'convenience' => '편의를 위해 <i class="pi pi-angle-up" ></i> 및 <i class="pi pi-angle-down" ></i> 버튼으로 %s 및 %s 값을 각각 +1, -1씩 바꾸고 그 변경을 전파할 수 있습니다.',
        'left-right-warn' => '<i class="text-warning-600 pi pi-chevron-circle-left" ></i> 및 <i class="text-warning-600 pi pi-chevron-circle-right" ></i> 표시는 %s 값(또는 %s 값)이 다른 곳에 중복되어 있음을 뜻합니다.',
        'parent-marked' => '<span class="font-bold text-danger-600">상위 ID</span>가 표시되어 있으면 %s 및 %s 값이 Nested Set 트리 구조를 만족하지 않는다는 뜻입니다. <span class="font-bold text-danger-600">상위 ID</span> 또는 %s/%s 값을 수정하세요.',
        'slowness' => '앨범 수가 많으면 이 페이지가 느려집니다.',
    ],
    'buttons' => [
        'reset' => '초기화',
        'check' => '검사',
        'apply' => '적용',
    ],
    'no-changes' => '적용할 변경 사항이 없습니다.',
    'table' => [
        'title' => '제목',
        'left' => '왼쪽',
        'right' => '오른쪽',
        'id' => 'ID',
        'parent' => '상위 ID',
    ],
    'errors' => [
        'invalid' => '잘못된 트리입니다!',
        'invalid_details' => '이 상태는 확실히 손상된 상태이므로 적용하지 않습니다.',
        'invalid_left' => '앨범 %s의 왼쪽 값이 잘못되었습니다.',
        'invalid_right' => '앨범 %s의 오른쪽 값이 잘못되었습니다.',
        'invalid_left_right' => '앨범 %s의 왼쪽/오른쪽 값이 잘못되었습니다. 왼쪽 값은 오른쪽 값보다 반드시 작아야 합니다: %s < %s.',
        'duplicate_left' => '앨범 %s의 왼쪽 값 %s이(가) 중복되었습니다.',
        'duplicate_right' => '앨범 %s의 오른쪽 값 %s이(가) 중복되었습니다.',
        'parent' => '앨범 %s의 상위 ID %s이(가) 예상과 다릅니다.',
        'unknown' => '앨범 %s에 알 수 없는 오류가 있습니다.',
    ],
];
