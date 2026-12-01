<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

return [
	'preview' => [
		'title' => 'Pratinjau Watermark',
		'se_required' => 'Modul watermark memerlukan Lychee Supporter Edition (SE) atau Pratinjau SE untuk diaktifkan.',

		'section_settings' => 'Pengaturan Watermark',
		'section_preview' => 'Pratinjau Langsung',
		'disclaimer' => 'Pratinjau ini memberikan gambaran tentang tampilan watermark. Hasil akhir pada foto asli Anda mungkin sedikit berbeda.',

		'watermark_photo_id' => 'ID Foto Watermark',
		'watermark_photo_id_placeholder' => 'ID foto 24 karakter',
		'watermark_photo_id_hint' => 'ID foto dari gambar yang digunakan sebagai watermark. Buka foto dan salin 24 karakter terakhir dari URL.',

		'preview_photo_id' => 'ID Foto Latar Belakang',
		'preview_photo_id_placeholder' => 'ID foto 24 karakter',
		'preview_photo_id_hint' => 'Masukkan ID foto untuk digunakan sebagai latar belakang pratinjau.',

		'size' => 'Ukuran (:value%)',
		'opacity' => 'Opasitas (:value%)',
		'position' => 'Posisi',
		'position_options' => [
			'top-left' => 'Kiri Atas',
			'top' => 'Tengah Atas',
			'top-right' => 'Kanan Atas',
			'left' => 'Tengah Kiri',
			'center' => 'Tengah',
			'right' => 'Tengah Kanan',
			'bottom-left' => 'Kiri Bawah',
			'bottom' => 'Tengah Bawah',
			'bottom-right' => 'Kanan Bawah',
		],

		'section_shift' => 'Pergeseran / Ofset',
		'shift_type' => 'Satuan Pergeseran',
		'shift_type_options' => [
			'relative' => 'Relatif (%)',
			'absolute' => 'Absolut (px)',
		],
		'shift_type_hint' => 'Pergeseran relatif adalah persentase dari ukuran gambar; pergeseran absolut adalah jumlah piksel tetap.',
		'shift_mode_use_slider' => 'Gunakan penggeser',
		'shift_mode_use_classic' => 'Gunakan input angka',
		'shift_x' => 'Pergeseran Horizontal (:value)',
		'shift_x_direction_options' => [
			'left' => 'Kiri',
			'right' => 'Kanan',
		],
		'shift_y' => 'Pergeseran Vertikal (:value)',
		'shift_y_direction_options' => [
			'up' => 'Atas',
			'down' => 'Bawah',
		],
		'reset_to_zero' => 'Setel ulang ke 0',

		'save' => 'Simpan Pengaturan',
		'saved' => 'Pengaturan watermark berhasil disimpan.',
		'save_error' => 'Gagal menyimpan pengaturan watermark.',
		'save_requires_se' => 'Menyimpan pengaturan watermark memerlukan lisensi Supporter Edition (SE) penuh. Pratinjau SE hanya mengizinkan pratinjau efek.',

		'no_watermark_image' => 'Tidak ada gambar watermark yang dikonfigurasi. Masukkan ID foto watermark dan klik "Muat" untuk pratinjau.',
		'no_preview_photo' => 'Masukkan ID foto latar belakang di atas untuk mempratinjau lapisan watermark.',
		'photo_load_error' => 'Tidak dapat memuat foto. Pastikan ID benar dan Anda memiliki akses ke foto tersebut.',
		'watermark_load_error' => 'Tidak dapat memuat gambar watermark. Pastikan ID foto benar.',
	],
];
