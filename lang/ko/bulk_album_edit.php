<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

return [
    /*
    |--------------------------------------------------------------------------
    | Bulk Album Edit admin page
    |--------------------------------------------------------------------------
    */

    'title' => '앨범 일괄 편집',
    'description' => '여러 앨범의 메타데이터와 공개 설정을 한 번에 편집합니다.',
    'warning' => '여기서 변경한 내용은 즉시 적용되며 되돌릴 수 없습니다. 태그 앨범은 표시되지 않습니다.',

    // Table columns
    'col_title' => '제목',
    'col_owner' => '소유자',
    'col_license' => '라이선스',
    'col_is_nsfw' => '민감',
    'col_is_public' => '공개',
    'col_is_link_required' => '링크',
    'col_grants_full_photo_access' => '전체 사진',
    'col_grants_download' => '다운로드',
    'col_grants_upload' => '업로드',
    'col_photo_sorting' => '사진 정렬',
    'col_album_sorting' => '앨범 정렬',
    'col_created_at' => '생성일',
    'taken_range' => '촬영: :range',
    'taken_none' => '데이터 없음',

    // Filter
    'filter_placeholder' => '제목으로 검색...',

    // Pagination
    'per_page' => '페이지당',
    'total_selected' => '앨범 :n개 선택됨|앨범 :n개 선택됨',
    'select_all_page' => '이 페이지 모두 선택',
    'select_all_matching' => '일치하는 항목 모두 선택',
    'cap_warning' => '처음 1,000개 앨범만 선택되었습니다.',

    // Mode toggle
    'mode_paginated' => '페이지 나누기',
    'mode_infinite' => '무한 스크롤',

    // Action buttons
    'action_delete' => '삭제',
    'action_set_owner' => '소유자 지정',
    'action_edit_fields' => '항목 편집',

    // Edit Fields modal
    'edit_fields_title' => '항목 편집',
    'edit_fields_description' => '체크한 항목만 업데이트됩니다. 값을 비워 두면 해당 항목이 지워집니다.',
    'section_metadata' => '메타데이터',
    'section_visibility' => '공개 범위',
    'field_description' => '설명',
    'field_copyright' => '저작권',
    'field_license' => '라이선스',
    'field_photo_layout' => '사진 레이아웃',
    'field_photo_sorting_col' => '사진 정렬 기준',
    'field_photo_sorting_order' => '사진 정렬 순서',
    'field_album_sorting_col' => '앨범 정렬 기준',
    'field_album_sorting_order' => '앨범 정렬 순서',
    'field_album_thumb_aspect_ratio' => '썸네일 가로세로 비율',
    'field_album_timeline' => '앨범 타임라인',
    'field_photo_timeline' => '사진 타임라인',
    'field_published_at' => '플로우 게시일',
    'field_is_nsfw' => '민감',
    'field_is_public' => '공개',
    'field_is_link_required' => '링크 필요',
    'field_grants_full_photo_access' => '전체 사진 접근',
    'field_grants_download' => '다운로드',
    'field_grants_upload' => '업로드(SE)',
    'apply' => '적용',
    'cancel' => '취소',

    // Set Owner modal
    'set_owner_title' => '소유자 지정',
    'set_owner_description' => '선택한 모든 앨범이 최상위로 이동하며, 하위 항목도 함께 이전됩니다.',
    'set_owner_select_user' => '새 소유자 선택',
    'transfer' => '이전',

    // Delete confirmation modal
    'delete_title' => '앨범 삭제',
    'delete_confirm' => '앨범 :count개와 그 하위 앨범 및 사진을 모두 영구 삭제하려고 합니다. 이 작업은 되돌릴 수 없습니다.|앨범 :count개와 그 하위 앨범 및 사진을 모두 영구 삭제하려고 합니다. 이 작업은 되돌릴 수 없습니다.',
    'confirm_delete' => '삭제 확인',

    // Toasts
    'success_patch' => '앨범을 업데이트했습니다.',
    'success_set_owner' => '소유권을 이전했습니다.',
    'success_delete' => '앨범을 삭제했습니다.',
    'error_load' => '앨범을 불러오지 못했습니다.',
    'error_load_ids' => '앨범 ID를 불러오지 못했습니다.',
    'error_patch' => '앨범을 업데이트하지 못했습니다.',
    'error_missing_timezone' => '게시일의 시간대를 선택하세요.',
    'error_set_owner' => '소유권을 이전하지 못했습니다.',
    'error_delete' => '앨범을 삭제하지 못했습니다.',
    'error_load_users' => '사용자를 불러오지 못했습니다.',
];
