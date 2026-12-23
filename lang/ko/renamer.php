<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Renamer Rules
    |--------------------------------------------------------------------------
    */

    // Page title
    'title' => '이름 바꾸기 규칙',

    // Modal titles
    'create_rule' => '이름 바꾸기 규칙 만들기',
    'edit_rule' => '이름 바꾸기 규칙 편집',

    // Form fields
    'rule_name' => '규칙 이름',
    'description' => '설명',
    'pattern' => '패턴',
    'replacement' => '바꿀 내용',
    'mode' => '모드',
    'order' => '순서',
    'enabled' => '사용',
    'photo_rule' => '사진에 적용되는 규칙',
    'album_rule' => '앨범에 적용되는 규칙',

    // Form placeholders and help text
    'description_placeholder' => '이 규칙이 하는 일에 대한 설명(선택 사항)',
    'pattern_help' => '일치시킬 패턴 (예: IMG_, DSC_)',
    'replacement_help' => '바꿀 텍스트 (예: Photo_, Camera_)',
    'order_help' => '숫자가 낮을수록 먼저 처리됩니다(1 = 가장 높은 우선순위)',
    'enabled_help' => '(사용 중인 규칙만 이름 바꾸기에 적용됩니다)',

    // Mode options
    'mode_first' => '첫 번째 항목',
    'mode_all' => '모든 항목',
    'mode_regex' => '정규 표현식',
    'mode_trim' => '공백 제거',
    'mode_strtolower' => '소문자',
    'mode_strtoupper' => '대문자',
    'mode_ucwords' => '각 단어 첫 글자 대문자',
    'mode_ucfirst' => '첫 글자 대문자',

    'mode_first_description' => '처음 일치하는 항목만 바꿉니다',
    'mode_all_description' => '일치하는 모든 항목을 바꿉니다',
    'mode_regex_description' => '정규 표현식 패턴으로 일치시킵니다',
    'mode_trim_description' => '앞뒤 공백을 제거합니다',
    'mode_strtolower_description' => '문자열을 소문자로 바꿉니다',
    'mode_strtoupper_description' => '문자열을 대문자로 바꿉니다',
    'mode_ucwords_description' => '각 단어의 첫 글자를 대문자로 바꿉니다',
    'mode_ucfirst_description' => '첫 글자만 대문자로 바꿉니다',

    'regex_help' => '정규 표현식을 사용해 패턴을 일치시킵니다. 예를 들어 <code>IMG_1234.jpeg</code>를 <code>1234_JPG.jpeg</code>로 바꾸려면 찾을 패턴에 <code>/IMG_(\\d+)/</code>, 바꿀 내용에 <code>$1_JPG</code>를 입력하면 됩니다. 아래 링크에서 더 많은 설명과 예시를 볼 수 있습니다.',

    // Buttons
    'cancel' => '취소',
    'create' => '만들기',
    'update' => '업데이트',
    'create_first_rule' => '첫 규칙 만들기',

    // Validation messages
    'rule_name_required' => '규칙 이름은 필수입니다',
    'pattern_required' => '패턴은 필수입니다',
    'replacement_required' => '바꿀 내용은 필수입니다',
    'mode_required' => '모드는 필수입니다',
    'order_positive' => '순서는 양수여야 합니다',

    // Success messages
    'rule_created' => '이름 바꾸기 규칙을 만들었습니다',
    'rule_updated' => '이름 바꾸기 규칙을 업데이트했습니다',
    'rule_deleted' => '이름 바꾸기 규칙을 삭제했습니다',

    // Error messages
    'failed_to_create' => '이름 바꾸기 규칙을 만들지 못했습니다',
    'failed_to_update' => '이름 바꾸기 규칙을 업데이트하지 못했습니다',
    'failed_to_delete' => '이름 바꾸기 규칙을 삭제하지 못했습니다',
    'failed_to_load' => '이름 바꾸기 규칙을 불러오지 못했습니다',

    // List view
    'rules_count' => '규칙 :count개',
    'no_rules' => '이름 바꾸기 규칙이 없습니다',
    'loading' => '이름 바꾸기 규칙을 불러오는 중...',
    'pattern_label' => '패턴',
    'replace_with_label' => '바꿀 내용',
    'photo' => '사진',
    'album' => '앨범',

    // Delete confirmation
    'confirm_delete_header' => '삭제 확인',
    'confirm_delete_message' => '":rule" 규칙을 삭제할까요?',
    'delete' => '삭제',

    // Status messages
    'success' => '성공',
    'error' => '오류',

    // Placeholders
    'select_mode' => '이름 바꾸기 모드 선택',
    'execution_order' => '실행 순서',

    // Test functionality
    'test_input_placeholder' => '이름 바꾸기 규칙을 시험할 파일 이름을 입력하세요 (예: IMG_1234.jpg)',
    'test_original' => '원본',
    'test_result' => '결과',
    'test_failed' => '이름 바꾸기 규칙을 시험하지 못했습니다',
    'apply_photo_rules' => '사진 규칙 적용',
    'apply_album_rules' => '앨범 규칙 적용',
];
