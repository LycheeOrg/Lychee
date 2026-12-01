<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

return [
	/*
	|--------------------------------------------------------------------------
	| Landing page configuration (admin page shell)
	|--------------------------------------------------------------------------
	*/

	'title' => 'Halaman Utama',
	'tab_settings' => 'Pengaturan',
	'tab_links' => 'Tautan',
	'tab_featured' => 'Unggulan',

	'section_layout' => 'Tata Letak & Struktur',
	'section_hero' => 'Hero',
	'section_background_landscape' => 'Latar Belakang (Lanskap)',
	'section_background_portrait' => 'Latar Belakang (Potret)',
	'section_cta_position' => 'Posisi Tombol Ajakan Bertindak (CTA)',
	'section_login_position' => 'Panel Masuk',
	'section_meridian' => 'Rail Meridian',
	'section_content' => 'Konten',

	'field_layout' => 'Tata Letak',
	'field_intro_screen_enabled' => 'Layar pembuka (splash screen)',
	'field_hero_text_position' => 'Posisi teks hero',
	'field_hero_text_color' => 'Warna teks hero',
	'field_hero_text_opacity' => 'Opasitas teks hero',
	'field_animation_preset' => 'Preset animasi',
	'field_backdrop_opacity' => 'Opasitas latar belakang (:value%)',
	'field_cta_text' => 'teks',
	'field_cta_text_placeholder' => 'Kosongkan untuk menggunakan bawaan tata letak',
	'field_about_enabled' => 'Bagian tentang',
	'field_about_text' => 'Teks tentang',

	'field_background_mode' => 'Sumber',
	'background_mode_options' => [
		'static' => 'URL',
		'photo_id' => 'ID Foto',
		'random' => 'Foto publik acak',
		'latest_album_cover' => 'Sampul album terbaru',
		'random_from_album' => 'Foto acak dari album',
	],
	'field_background_url' => 'URL Gambar',
	'field_background_url_placeholder' => 'https://…',
	'field_background_photo_id' => 'ID Foto',
	'field_background_photo_id_placeholder' => 'ID foto 24 karakter',
	'field_background_photo_id_hint' => 'ID foto dari gambar yang akan digunakan. Buka foto dan salin 24 karakter terakhir dari URL.',
	'field_background_album_id' => 'ID Album',
	'field_background_album_id_placeholder' => 'ID album 24 karakter',
	'background_load_error' => 'Tidak dapat memuat foto. Pastikan ID sudah benar dan Anda memiliki akses ke foto tersebut.',
	'background_mode_hint' => [
		'random' => 'Foto publik acak dipilih pada setiap pemuatan halaman.',
		'latest_album_cover' => 'Sampul album publik yang paling baru dipublikasikan digunakan.',
		'random_from_album' => 'Foto acak dari album ini dipilih pada setiap pemuatan halaman. Pratinjau hanya diperbarui setelah disimpan.',
	],

	'preview_orientation_landscape' => 'Pratinjau latar belakang lanskap',
	'preview_orientation_portrait' => 'Pratinjau latar belakang potret',

	'field_cta_position' => 'Posisi',
	'cta_position_options' => [
		'top-left' => 'Kiri Atas',
		'top' => 'Tengah Atas',
		'top-right' => 'Kanan Atas',
		'left' => 'Kiri Tengah',
		'center' => 'Tengah',
		'right' => 'Kanan Tengah',
		'bottom-left' => 'Kiri Bawah',
		'bottom' => 'Tengah Bawah',
		'bottom-right' => 'Kanan Bawah',
	],
	'field_cta_shift_type' => 'Unit pergeseran',
	'cta_shift_type_options' => [
		'relative' => 'Relatif (%)',
		'absolute' => 'Absolut (px)',
	],
	'cta_shift_type_hint' => 'Pergeseran relatif adalah persentase dari ukuran viewport; pergeseran absolut adalah jumlah piksel tetap.',
	'field_cta_shift_x' => 'Pergeseran Horizontal (:value)',
	'cta_shift_x_direction_options' => [
		'left' => 'Kiri',
		'right' => 'Kanan',
	],
	'field_cta_shift_y' => 'Pergeseran Vertikal (:value)',
	'cta_shift_y_direction_options' => [
		'up' => 'Atas',
		'down' => 'Bawah',
	],
	'reset_to_zero' => 'Atur ulang ke 0',

	'field_login_position' => 'Posisi',
	'login_position_options' => [
		'side' => 'Samping',
		'center' => 'Tengah',
	],
	'field_login_position_hint' => 'Pada layar sempit, panel masuk selalu berada di tengah di bawah hero, terlepas dari pengaturan ini. Panel ini muncul dari tepi arah baca jika preset animasi adalah "Slide reveal" atau "Parallax scroll".',

	'field_meridian_explore_offset' => 'Tinggi label jelajahi (:value%)',
	'field_meridian_contact_offset' => 'Tinggi label kontak (:value%)',
	'field_meridian_offset_hint' => 'Seberapa jauh ke bawah rail tinggi penuh labelnya berada: 0% adalah bagian atas, 100% adalah bagian bawah.',
	'field_meridian_explore_line_position' => 'Posisi rail jelajahi (:value%)',
	'field_meridian_contact_line_position' => 'Posisi rail kontak (:value%)',
	'field_meridian_line_position_hint' => 'Seberapa jauh dari tepi kiri setiap rail berada: 0% adalah tepi kiri, 100% adalah tepi kanan. Rail jelajahi selalu memusatkan dirinya sendiri saat rail kontak dinonaktifkan.',

	'preview_title' => 'Pratinjau Langsung',
	'preview_hint' => 'Diperbarui secara instan saat Anda melakukan edit — tidak ada yang disimpan hingga Anda mengklik Simpan.',
	'flat_list_hint' => 'Pengaturan ini juga dapat diedit dari daftar Pengaturan umum.',

	'save' => 'Simpan',
	'saved' => 'Pengaturan halaman utama berhasil disimpan.',
	'save_error' => 'Gagal menyimpan pengaturan halaman utama.',

	'se_required' => 'Tata letak/preset ini memerlukan Lychee SE.',
];
