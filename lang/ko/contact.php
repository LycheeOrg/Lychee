<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Contact form page
    |--------------------------------------------------------------------------
    */
    'title' => '문의하기',
    'description' => '여러분의 의견을 기다립니다!',
    'name_label' => '이름',
    'name_placeholder' => '이름',
    'email_label' => '이메일 또는 연락 방법',
    'email_placeholder' => 'your@email.com',
    'message_label' => '메시지',
    'message_placeholder' => '메시지를 입력하세요...',
    'security_question_label' => '보안 질문',
    'security_answer_placeholder' => '답변',
    'sample_qa_label' => '예시 질문과 답변',
    'consent_label' => '다음에 동의합니다:',
    'consent_privacy_link' => '개인정보 처리방침',
    'name_required_error' => '이름을 입력하세요.',
    'email_required_error' => '연락 방법을 입력하세요.',
    'message_min_length_error' => '메시지는 10자 이상이어야 합니다.',
    'security_answer_required_error' => '보안 질문에 답하세요.',
    'consent_required_error' => '개인정보 처리방침에 동의해야 합니다.',
    'submit_button' => '메시지 보내기',
    'clear_button' => '지우기',
    'success_message' => '메시지를 보내 주셔서 감사합니다. 곧 답변드리겠습니다.',
    'submit_error' => '메시지를 보내는 중 오류가 발생했습니다. 다시 시도하세요.',
    'rate_limit_error' => '제출 횟수가 너무 많습니다. 잠시 후 다시 시도하세요.',
    'validation_error' => '아래 오류를 수정하세요.',

    /*
    |--------------------------------------------------------------------------
    | Admin contact messages page
    |--------------------------------------------------------------------------
    */
    'admin' => [
        'title' => '문의 메시지',
        'description' => '문의 양식으로 제출된 메시지입니다.',
        'no_messages' => '아직 문의 메시지가 없습니다.',
        'name_column' => '이름',
        'email_column' => '이메일',
        'message_column' => '메시지',
        'date_column' => '날짜',
        'read_column' => '읽음',
        'search_placeholder' => '메시지 검색...',
        'filter_unread' => '읽지 않음',
        'filter_read' => '읽음',
        'filter_all' => '전체',
        'mark_read' => '읽음으로 표시',
        'mark_unread' => '읽지 않음으로 표시',
        'delete_confirm_header' => '메시지 삭제',
        'delete_confirm_message' => '":name" 님의 메시지를 삭제할까요?',
        'delete_warning' => '이 작업은 되돌릴 수 없습니다.',
        'delete_success' => '메시지를 삭제했습니다.',
        'delete_error' => '메시지를 삭제하지 못했습니다.',
        'update_error' => '메시지를 업데이트하지 못했습니다.',
        'cancel' => '취소',
        'delete' => '삭제',
    ],
];
