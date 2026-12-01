<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

return [
	/*
	|--------------------------------------------------------------------------
	| Gallery sizes: preview page and live drawer (Feature 110)
	|--------------------------------------------------------------------------
	*/

	'title' => 'Ukuran galeri',
	'live_title' => 'Ukuran galeri (langsung)',
	'live_hint' => 'Perubahan berlaku pada galeri di balik panel ini. Menutup tanpa menyimpan akan membatalkannya.',
	'spotlight_action' => 'Sesuaikan ukuran galeri (langsung)',
	'not_allowed' => 'Hanya administrator yang dapat mengubah ukuran galeri.',

	'section_albums' => 'Album',
	'section_photos' => 'Foto',
	'section_placeholders' => 'Tempat Penampung',

	'album_min_width' => 'Lebar ubin minimum',
	'album_aspect_ratio' => 'Rasio aspek',
	'albums_per_row_mobile' => 'Per baris di ponsel',
	'layout' => 'Tata Letak',
	'layouts' => [
		'justified' => 'Diratakan',
		'masonry' => 'Susun bata',
		'square' => 'Persegi',
		'grid' => 'Kisi',
	],
	'gap' => 'Jarak',
	'justified_row_height' => 'Tinggi baris (diratakan)',
	'masonry_column_width' => 'Lebar kolom (susun bata)',
	'grid_column_width' => 'Lebar kolom (kisi)',
	'square_column_width' => 'Lebar kolom (persegi)',
	'px' => ':value px',

	'album_count' => 'Album',
	'photo_count' => 'Foto',
	'shuffle' => 'Acak',
	'album_title' => 'Album :n',

	'width' => 'Lebar',
	'presets' => [
		'phone' => 'Ponsel',
		'tablet' => 'Tablet',
		'laptop' => 'Laptop',
		'desktop' => 'Desktop',
		'wide' => 'Lebar',
		'window' => 'Jendela ini',
	],
	'shown_at' => ':width px · ditampilkan pada skala :scale %',
	'summary' => ':albums album per baris · :rows baris foto',

	'unsaved' => 'Perubahan belum disimpan',
	'save' => 'Simpan',
	'revert' => 'Kembalikan',
	'close' => 'Tutup',
	'saved' => 'Ukuran galeri disimpan',
	'save_error' => 'Tidak dapat menyimpan ukuran galeri',
	'load_error' => 'Tidak dapat memuat pengaturan',
	'reset_hint' => 'Klik dua kali untuk memulihkan nilai yang disimpan',
	'live_empty' => 'Tidak ada apa pun di halaman ini yang menggunakan ukuran ini.',
];
