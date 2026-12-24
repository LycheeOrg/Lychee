<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

return [
    /*
    |--------------------------------------------------------------------------
    | Landing page extra links (admin CRUD)
    |--------------------------------------------------------------------------
    */

    'title' => '추가 링크',
    'description' => '랜딩 페이지의 탐색 메뉴 및/또는 바닥글에 표시할 추가 링크 목록을 원하는 순서로 관리합니다.',

    // Empty state
    'no_links' => '아직 설정한 추가 링크가 없습니다.',
    'create_first' => '첫 링크 만들기',

    // Table columns
    'col_label' => '레이블',
    'col_url' => 'URL',
    'col_placement' => '위치',
    'col_enabled' => '사용',
    'col_actions' => '작업',

    // Placement labels
    'placement_nav' => '탐색 메뉴',
    'placement_footer' => '바닥글',
    'placement_both' => '탐색 메뉴 및 바닥글',

    // Built-in links (Gallery, Contact)
    'badge_built_in' => '기본 제공',
    'built_in_cannot_delete' => '이 기본 제공 링크는 삭제할 수 없습니다. 대신 사용 안 함으로 설정하거나 다른 링크처럼 순서를 바꿀 수 있습니다.',
    'built_in_url_hint' => '기본 제공 링크이므로 대상을 변경할 수 없습니다.',

    // Buttons
    'create' => '링크 만들기',
    'edit' => '편집',
    'delete' => '삭제',
    'cancel' => '취소',
    'save' => '저장',

    // Form fields
    'field_label' => '레이블',
    'field_label_placeholder' => '예: Instagram',
    'field_url' => 'URL',
    'field_url_placeholder' => 'https://example.com',
    'field_placement' => '위치',
    'field_open_in_new_tab' => '새 탭에서 열기',
    'field_enabled' => '사용',

    // Modal titles
    'modal_create_title' => '링크 만들기',
    'modal_edit_title' => '링크 편집',

    // Delete confirmation
    'confirm_delete_header' => '링크 삭제',
    'confirm_delete_message' => '":label" 링크를 삭제할까요? 이 작업은 되돌릴 수 없습니다.',

    // Toasts
    'created' => '링크를 만들었습니다.',
    'updated' => '링크를 업데이트했습니다.',
    'deleted' => '링크를 삭제했습니다.',
    'reordered' => '링크 순서를 바꿨습니다.',
    'error_load' => '링크를 불러오지 못했습니다.',
    'error_save' => '링크를 저장하지 못했습니다.',
    'error_delete' => '링크를 삭제하지 못했습니다.',
    'error_reorder' => '링크 순서를 바꾸지 못했습니다.',
];
