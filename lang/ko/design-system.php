<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

return [
	'title' => '디자인 시스템',
	'description' => 'v8 프런트엔드가 실제로 사용하는 토큰과 컴포넌트의 실시간 참고 자료입니다. 이 페이지의 모든 색상 견본과 컨트롤은 현재 사용 중인 실제 CSS 사용자 정의 속성과 Nuxt UI 컴포넌트를 읽어 오므로, 정적인 목업처럼 실제와 어긋날 일이 없습니다.',

	'sections' => [
		'foundations' => '기초',
		'colors' => '색상 팔레트',
		'typography' => '타이포그래피',
		'buttons' => '버튼',
		'badges' => '배지 및 칩',
		'forms' => '양식 컨트롤',
		'feedback' => '피드백 및 상태',
		'radius' => '모서리 반경 및 높이',
	],

	'loading' => [
		'full_page' => '전체 페이지 로더',
		'full_page_description' => '느리게 순차적으로 나타남 — 화면을 불러오는 동안 전체 화면 가림막 뒤에서 사용합니다.',
		'mini_spinner' => '미니 스피너',
		'mini_spinner_description' => '빠른 변형, 즉시 표시됨 — 버튼, 목록, 작은 로딩 상태에서 인라인으로 사용합니다.',
	],

	'foundations' => [
		'system' => '컴포넌트 키트',
		'system_value' => 'Tailwind CSS v4 기반 @nuxt/ui',
		'body_font' => '본문 글꼴',
		'body_font_value' => 'Libre Franklin, 자체 호스팅(아랍어/페르시아어는 Vazirmatn)',
		'mono_font' => '고정폭 글꼴',
		'mono_font_value' => '시스템 고정폭 글꼴 스택(ui-monospace)',
		'icons' => '아이콘 세트',
		'icons_value' => 'Lucide, Iconify(UIcon) 사용',
		'theme' => '테마',
		'theme_value' => '단일 다크/라이트 테마, 설정에서 전환 — 섹션별 재정의 없음',
	],

	'colors' => [
		'primary' => 'Primary — 브랜드 색상, 주요 동작, 링크, 활성 상태',
		'secondary' => 'Secondary — 보조 동작 및 선택',
		'neutral' => 'Neutral — 텍스트, 테두리, 바탕(라이트 모드는 Slate, 다크 모드는 Zinc)',
		'success' => 'Success — 확인, 긍정적 상태',
		'warning' => 'Warning — 주의, 진행을 막지 않는 문제',
		'error' => 'Error — 파괴적 동작, 실패',
		'info' => 'Info — 안내 메시지',
		'resolved_from' => ':token에서 실시간으로 읽어 옴',
	],

	'typography' => [
		'display' => '디스플레이',
		'heading' => '제목',
		'body' => '본문 텍스트',
		'body_sample' => '다람쥐 헌 쳇바퀴에 타고파 — 앨범 제목, 양식 레이블, 일상적인 문구가 이 글꼴 스택으로 표시됩니다.',
		'mono' => '고정폭',
		'mono_sample' => 'file_name.jpg · f/3.5 · ISO 125',
		'emphasis' => '텍스트 강조 단계',
		'emphasis_sample' => '지난 몇 년간 오늘 찍은 사진',
	],

	'buttons' => [
		'intro' => '버튼 시스템이 지원하는 모든 색상을 앱 전반에서 실제로 쓰는 변형으로 보여 줍니다.',
	],

	'forms' => [
		'input_label' => '앨범 제목',
		'input_placeholder' => '교토의 여름',
		'select_label' => '정렬 기준',
		'checkbox_label' => '민감한 앨범 표시',
		'switch_label' => '공개 앨범',
		'switch_description' => '링크가 있는 사람은 누구나 이 앨범을 볼 수 있습니다',
		'textarea_label' => '설명',
		'textarea_placeholder' => '이 앨범에 대한 설명을 추가하세요…',
		'radio_legend' => '태그 일치 방식',
	],

	'feedback' => [
		'alert_info' => '이 앨범에 새 사진이 추가되었습니다.',
		'alert_success' => '설정을 저장했습니다.',
		'alert_warning' => '이 앨범은 링크가 있는 사람 누구에게나 표시됩니다.',
		'alert_error' => '서버에 연결할 수 없습니다 — 변경 사항이 저장되지 않았습니다.',
		'empty_title' => '아직 공유한 항목이 없습니다',
		'empty_description' => '첫 앨범을 공유하면 공유한 앨범과 그 권한이 여기에 표시됩니다.',
	],
];
