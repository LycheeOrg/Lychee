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

	'title' => 'Edit Album Massal',
	'description' => 'Edit metadata dan pengaturan visibilitas untuk beberapa album sekaligus.',
	'warning' => 'Perubahan yang dibuat di sini langsung diterapkan dan tidak dapat dibatalkan. Album tag tidak ditampilkan.',

	// Table columns
	'col_title' => 'Judul',
	'col_owner' => 'Pemilik',
	'col_license' => 'Lisensi',
	'col_is_nsfw' => 'Sensitif',
	'col_is_public' => 'Publik',
	'col_is_link_required' => 'Tautan',
	'col_grants_full_photo_access' => 'Foto Penuh',
	'col_grants_download' => 'Unduh',
	'col_grants_upload' => 'Unggah',
	'col_photo_sorting' => 'Urutan Foto',
	'col_album_sorting' => 'Urutan Album',
	'col_created_at' => 'Dibuat',
	'taken_range' => 'Diambil: :range',
	'taken_none' => 'Tidak ada data',

	// Filter
	'filter_placeholder' => 'Cari berdasarkan judul...',

	// Pagination
	'per_page' => 'Per halaman',
	'total_selected' => ':n album dipilih|:n album dipilih',
	'select_all_page' => 'Pilih semua di halaman ini',
	'select_all_matching' => 'Pilih semua yang cocok',
	'cap_warning' => 'Hanya 1.000 album pertama yang dipilih.',

	// Mode toggle
	'mode_paginated' => 'Berpaginasi',
	'mode_infinite' => 'Guliran tak terbatas',

	// Action buttons
	'action_delete' => 'Hapus',
	'action_set_owner' => 'Atur Pemilik',
	'action_edit_fields' => 'Edit Kolom',

	// Edit Fields modal
	'edit_fields_title' => 'Edit Kolom',
	'edit_fields_description' => 'Hanya kolom yang dicentang yang akan diperbarui. Nilai kosong akan mengosongkan kolom.',
	'section_metadata' => 'Metadata',
	'section_visibility' => 'Visibilitas',
	'field_description' => 'Deskripsi',
	'field_copyright' => 'Hak Cipta',
	'field_license' => 'Lisensi',
	'field_photo_layout' => 'Tata Letak Foto',
	'field_photo_sorting_col' => 'Kolom Urutan Foto',
	'field_photo_sorting_order' => 'Arah Urutan Foto',
	'field_album_sorting_col' => 'Kolom Urutan Album',
	'field_album_sorting_order' => 'Arah Urutan Album',
	'field_album_thumb_aspect_ratio' => 'Rasio Aspek Thumbnail',
	'field_album_timeline' => 'Linimasa Album',
	'field_photo_timeline' => 'Linimasa Foto',
	'field_published_at' => 'Tanggal Publikasi Alur',
	'field_is_nsfw' => 'Sensitif',
	'field_is_public' => 'Publik',
	'field_is_link_required' => 'Tautan Diperlukan',
	'field_grants_full_photo_access' => 'Akses Foto Penuh',
	'field_grants_download' => 'Unduh',
	'field_grants_upload' => 'Unggah (SE)',
	'apply' => 'Terapkan',
	'cancel' => 'Batal',

	// Set Owner modal
	'set_owner_title' => 'Atur Pemilik',
	'set_owner_description' => 'Semua album yang dipilih akan dipindahkan ke tingkat akar dan sub-albumnya juga akan ditransfer.',
	'set_owner_select_user' => 'Pilih pemilik baru',
	'transfer' => 'Transfer',

	// Delete confirmation modal
	'delete_title' => 'Hapus Album',
	'delete_confirm' => 'Anda akan menghapus secara permanen :count album beserta seluruh sub-album dan fotonya. Tindakan ini tidak dapat dibatalkan.|Anda akan menghapus secara permanen :count album beserta seluruh sub-album dan foto mereka. Tindakan ini tidak dapat dibatalkan.',
	'confirm_delete' => 'Konfirmasi Hapus',

	// Toasts
	'success_patch' => 'Album berhasil diperbarui.',
	'success_set_owner' => 'Kepemilikan berhasil ditransfer.',
	'success_delete' => 'Album berhasil dihapus.',
	'error_load' => 'Gagal memuat album.',
	'error_load_ids' => 'Gagal memuat ID album.',
	'error_patch' => 'Gagal memperbarui album.',
	'error_missing_timezone' => 'Harap pilih zona waktu untuk tanggal publikasi.',
	'error_set_owner' => 'Gagal mentransfer kepemilikan.',
	'error_delete' => 'Gagal menghapus album.',
	'error_load_users' => 'Gagal memuat pengguna.',
];
