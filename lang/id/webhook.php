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

	'title' => 'Webhook',
	'description' => 'Konfigurasikan webhook keluar yang dipicu saat foto ditambahkan, dipindahkan, atau dihapus.',

	// Empty state
	'no_webhooks' => 'Belum ada webhook yang dikonfigurasi.',
	'create_first' => 'Buat webhook pertama Anda',

	// Table columns
	'col_name' => 'Nama',
	'col_event' => 'Peristiwa',
	'col_method' => 'Metode',
	'col_url' => 'URL',
	'col_format' => 'Format',
	'col_enabled' => 'Diaktifkan',
	'col_actions' => 'Tindakan',

	// Event labels
	'event_photo_add' => 'Foto Ditambahkan',
	'event_photo_move' => 'Foto Dipindahkan',
	'event_photo_delete' => 'Foto Dihapus',

	// Payload format labels
	'format_json' => 'JSON',
	'format_query_string' => 'Query String',

	// Buttons
	'create' => 'Buat Webhook',
	'edit' => 'Edit',
	'delete' => 'Hapus',
	'cancel' => 'Batal',
	'save' => 'Simpan',

	// Form fields
	'field_name' => 'Nama',
	'field_name_placeholder' => 'cth. Webhook Saya',
	'field_event' => 'Peristiwa',
	'field_method' => 'Metode HTTP',
	'field_url' => 'URL',
	'field_url_placeholder' => 'https://example.com/hook',
	'field_format' => 'Format Payload',
	'field_enabled' => 'Diaktifkan',
	'field_secret' => 'Rahasia',
	'field_secret_placeholder' => 'Biarkan kosong untuk mempertahankan rahasia yang ada',
	'field_secret_header' => 'Header Rahasia',
	'field_secret_header_placeholder' => 'X-Webhook-Secret',
	'field_send_photo_id' => 'Kirim ID Foto',
	'field_send_album_id' => 'Kirim ID Album',
	'field_send_title' => 'Kirim Judul',
	'field_send_size_variants' => 'Kirim Varian Ukuran',

	// Modal titles
	'modal_create_title' => 'Buat Webhook',
	'modal_edit_title' => 'Edit Webhook',

	// Delete confirmation
	'confirm_delete_header' => 'Hapus Webhook',
	'confirm_delete_message' => 'Apakah Anda yakin ingin menghapus webhook ":name"? Tindakan ini tidak dapat dibatalkan.',
	'delete_warning' => 'Tindakan ini tidak dapat dibatalkan.',

	// Toasts
	'created' => 'Webhook berhasil dibuat.',
	'updated' => 'Webhook berhasil diperbarui.',
	'deleted' => 'Webhook berhasil dihapus.',
	'error_load' => 'Gagal memuat webhook.',
	'error_save' => 'Gagal menyimpan webhook.',
	'error_delete' => 'Gagal menghapus webhook.',

	// Secret badge
	'has_secret' => 'Rahasia disetel',
	'no_secret' => 'Tanpa rahasia',
];
