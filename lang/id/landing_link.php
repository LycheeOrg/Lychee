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

	'title' => 'Tautan Tambahan',
	'description' => 'Kelola daftar tautan tambahan arbitrer dan berurutan yang ditampilkan pada navigasi dan/atau footer halaman utama.',

	// Empty state
	'no_links' => 'Belum ada tautan tambahan yang dikonfigurasi.',
	'create_first' => 'Buat tautan pertama Anda',

	// Table columns
	'col_label' => 'Label',
	'col_url' => 'URL',
	'col_placement' => 'Penempatan',
	'col_enabled' => 'Diaktifkan',
	'col_actions' => 'Tindakan',

	// Placement labels
	'placement_nav' => 'Navigasi',
	'placement_footer' => 'Footer',
	'placement_both' => 'Navigasi & Footer',

	// Built-in links (Gallery, Contact)
	'badge_built_in' => 'Bawaan',
	'built_in_cannot_delete' => 'Tautan bawaan ini tidak dapat dihapus. Nonaktifkan saja, atau urutkan ulang seperti tautan lainnya.',
	'built_in_url_hint' => 'Ini adalah tautan bawaan dan tujuannya tidak dapat diubah.',

	// Buttons
	'create' => 'Buat Tautan',
	'edit' => 'Edit',
	'delete' => 'Hapus',
	'cancel' => 'Batal',
	'save' => 'Simpan',

	// Form fields
	'field_label' => 'Label',
	'field_label_placeholder' => 'mis. Instagram',
	'field_url' => 'URL',
	'field_url_placeholder' => 'https://example.com',
	'field_placement' => 'Penempatan',
	'field_open_in_new_tab' => 'Buka di tab baru',
	'field_enabled' => 'Diaktifkan',

	// Modal titles
	'modal_create_title' => 'Buat Tautan',
	'modal_edit_title' => 'Edit Tautan',

	// Delete confirmation
	'confirm_delete_header' => 'Hapus Tautan',
	'confirm_delete_message' => 'Apakah Anda yakin ingin menghapus tautan ":label"? Tindakan ini tidak dapat dibatalkan.',

	// Toasts
	'created' => 'Tautan berhasil dibuat.',
	'updated' => 'Tautan berhasil diperbarui.',
	'deleted' => 'Tautan berhasil dihapus.',
	'reordered' => 'Tautan berhasil diurutkan ulang.',
	'error_load' => 'Gagal memuat tautan.',
	'error_save' => 'Gagal menyimpan tautan.',
	'error_delete' => 'Gagal menghapus tautan.',
	'error_reorder' => 'Gagal mengurutkan ulang tautan.',
];
