<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

return [
    /*
    |--------------------------------------------------------------------------
    | Webhook admin page
    |--------------------------------------------------------------------------
    */

    'title' => '웹훅',
    'description' => '사진이 추가, 이동, 삭제될 때 실행되는 발신 웹훅을 설정합니다.',

    // Empty state
    'no_webhooks' => '설정된 웹훅이 아직 없습니다.',
    'create_first' => '첫 웹훅 만들기',

    // Table columns
    'col_name' => '이름',
    'col_event' => '이벤트',
    'col_method' => '메서드',
    'col_url' => 'URL',
    'col_format' => '형식',
    'col_enabled' => '사용',
    'col_actions' => '작업',

    // Event labels
    'event_photo_add' => '사진 추가됨',
    'event_photo_move' => '사진 이동됨',
    'event_photo_delete' => '사진 삭제됨',

    // Payload format labels
    'format_json' => 'JSON',
    'format_query_string' => '쿼리 문자열',

    // Buttons
    'create' => '웹훅 만들기',
    'edit' => '편집',
    'delete' => '삭제',
    'cancel' => '취소',
    'save' => '저장',

    // Form fields
    'field_name' => '이름',
    'field_name_placeholder' => '예: 내 웹훅',
    'field_event' => '이벤트',
    'field_method' => 'HTTP 메서드',
    'field_url' => 'URL',
    'field_url_placeholder' => 'https://example.com/hook',
    'field_format' => '페이로드 형식',
    'field_enabled' => '사용',
    'field_secret' => '시크릿',
    'field_secret_placeholder' => '기존 시크릿을 유지하려면 비워 두세요',
    'field_secret_header' => '시크릿 헤더',
    'field_secret_header_placeholder' => 'X-Webhook-Secret',
    'field_send_photo_id' => '사진 ID 보내기',
    'field_send_album_id' => '앨범 ID 보내기',
    'field_send_title' => '제목 보내기',
    'field_send_size_variants' => '크기 변형 보내기',

    // Modal titles
    'modal_create_title' => '웹훅 만들기',
    'modal_edit_title' => '웹훅 편집',

    // Delete confirmation
    'confirm_delete_header' => '웹훅 삭제',
    'confirm_delete_message' => '":name" 웹훅을 삭제할까요? 이 작업은 되돌릴 수 없습니다.',
    'delete_warning' => '이 작업은 되돌릴 수 없습니다.',

    // Toasts
    'created' => '웹훅을 만들었습니다.',
    'updated' => '웹훅을 업데이트했습니다.',
    'deleted' => '웹훅을 삭제했습니다.',
    'error_load' => '웹훅을 불러오지 못했습니다.',
    'error_save' => '웹훅을 저장하지 못했습니다.',
    'error_delete' => '웹훅을 삭제하지 못했습니다.',

    // Secret badge
    'has_secret' => '시크릿 설정됨',
    'no_secret' => '시크릿 없음',
];
