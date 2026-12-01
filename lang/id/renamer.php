<?php

return [
	/*
	|--------------------------------------------------------------------------
	| Renamer Rules
	|--------------------------------------------------------------------------
	*/

	// Page title
	'title' => 'Aturan Pengganti Nama',

	// Modal titles
	'create_rule' => 'Buat Aturan Pengganti Nama',
	'edit_rule' => 'Edit Aturan Pengganti Nama',

	// Form fields
	'rule_name' => 'Nama Aturan',
	'description' => 'Deskripsi',
	'pattern' => 'Pola',
	'replacement' => 'Pengganti',
	'mode' => 'Mode',
	'order' => 'Urutan',
	'enabled' => 'Diaktifkan',
	'photo_rule' => 'Aturan diterapkan ke Foto',
	'album_rule' => 'Aturan diterapkan ke Album',

	// Form placeholders and help text
	'description_placeholder' => 'Deskripsi opsional tentang fungsi aturan ini',
	'pattern_help' => 'Pola yang dicocokkan (misal: IMG_, DSC_)',
	'replacement_help' => 'Teks pengganti (misal: Photo_, Camera_)',
	'order_help' => 'Angka lebih kecil diproses terlebih dahulu (1 = prioritas tertinggi)',
	'enabled_help' => '(Hanya aturan yang diaktifkan yang akan diterapkan selama penggantian nama)',

	// Mode options
	'mode_first' => 'Kemunculan pertama',
	'mode_all' => 'Semua kemunculan',
	'mode_regex' => 'Ekspresi reguler',
	'mode_trim' => 'Pangkas spasi',
	'mode_strtolower' => 'huruf kecil',
	'mode_strtoupper' => 'HURUF BESAR',
	'mode_ucwords' => 'Huruf Besar Setiap Kata',
	'mode_ucfirst' => 'Huruf besar di awal',

	'mode_first_description' => 'Ganti hanya kemunculan pertama',
	'mode_all_description' => 'Ganti semua kemunculan',
	'mode_regex_description' => 'Gunakan pencocokan pola regex',
	'mode_trim_description' => 'Pangkas spasi',
	'mode_strtolower_description' => 'Ubah string menjadi huruf kecil',
	'mode_strtoupper_description' => 'Ubah string menjadi HURUF BESAR',
	'mode_ucwords_description' => 'Kapitalisasi setiap kata',
	'mode_ucfirst_description' => 'Kapitalisasi hanya huruf pertama',

	'regex_help' => 'Gunakan ekspresi reguler untuk mencocokkan pola. Misalnya, untuk mengganti <code>IMG_1234.jpeg</code> dengan <code>1234_JPG.jpeg</code>, Anda dapat menggunakan <code>/IMG_(\d+)/</code> sebagai pencari dan <code>$1_JPG</code> sebagai pengganti. Anda dapat menemukan penjelasan dan contoh lebih lanjut di tautan berikut.',

	// Buttons
	'cancel' => 'Batal',
	'create' => 'Buat',
	'update' => 'Perbarui',
	'create_first_rule' => 'Buat aturan pertama Anda',

	// Validation messages
	'rule_name_required' => 'Nama aturan wajib diisi',
	'pattern_required' => 'Pola wajib diisi',
	'replacement_required' => 'Pengganti wajib diisi',
	'mode_required' => 'Mode wajib diisi',
	'order_positive' => 'Urutan harus berupa angka positif',

	// Success messages
	'rule_created' => 'Aturan pengganti nama berhasil dibuat',
	'rule_updated' => 'Aturan pengganti nama berhasil diperbarui',
	'rule_deleted' => 'Aturan pengganti nama berhasil dihapus',

	// Error messages
	'failed_to_create' => 'Gagal membuat aturan pengganti nama',
	'failed_to_update' => 'Gagal memperbarui aturan pengganti nama',
	'failed_to_delete' => 'Gagal menghapus aturan pengganti nama',
	'failed_to_load' => 'Gagal memuat aturan pengganti nama',

	// List view
	'rules_count' => ':count aturan',
	'no_rules' => 'Tidak ada aturan pengganti nama yang ditemukan',
	'loading' => 'Memuat aturan pengganti nama...',
	'pattern_label' => 'Pola',
	'replace_with_label' => 'Ganti dengan',
	'photo' => 'Foto',
	'album' => 'Album',

	// Delete confirmation
	'confirm_delete_header' => 'Konfirmasi Penghapusan',
	'confirm_delete_message' => 'Apakah Anda yakin ingin menghapus aturan ":rule"?',
	'delete' => 'Hapus',

	// Status messages
	'success' => 'Berhasil',
	'error' => 'Kesalahan',

	// Placeholders
	'select_mode' => 'Pilih mode penggantian nama',
	'execution_order' => 'Urutan eksekusi',

	// Test functionality
	'test_input_placeholder' => 'Masukkan nama file untuk menguji aturan pengganti nama Anda (misal: IMG_1234.jpg)',
	'test_original' => 'Asli',
	'test_result' => 'Hasil',
	'test_failed' => 'Gagal menguji aturan pengganti nama',
	'apply_photo_rules' => 'Terapkan aturan foto',
	'apply_album_rules' => 'Terapkan aturan album',
];
