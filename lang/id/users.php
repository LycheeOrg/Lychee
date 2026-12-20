<?php

return [
	/*
	|--------------------------------------------------------------------------
	| Users page
	|--------------------------------------------------------------------------
	*/
	'title' => 'Pengguna',
	'description' => 'Di sini Anda dapat mengelola pengguna instalasi Lychee Anda. Anda dapat membuat, mengedit, dan menghapus pengguna.',
	'create' => 'Buat pengguna baru',
	'username' => 'Nama pengguna',
	'password' => 'Kata Sandi',
	'legend' => 'Legenda',
	'upload_rights' => 'Jika dipilih, pengguna dapat mengunggah konten.',
	'edit_rights' => 'Jika dipilih, pengguna dapat mengubah profil mereka (nama pengguna, kata sandi).',
	'share_rights' => 'Jika dipilih, pengguna dapat membagikan album mereka dengan pengguna lain dan menjadikannya publik.',
	'content_rights' => 'Jika dipilih, pengguna dapat mengedit, memindahkan, dan menghapus konten mereka sendiri.',
	'mcp_rights' => 'Jika dipilih, pengguna dapat menghubungkan asisten AI melalui server MCP.',
	'upload_trust_level' => 'Tingkat kepercayaan unggahan — mengontrol apakah unggahan langsung bersifat publik.',
	'quota' => 'Jika disetel, pengguna memiliki kuota ruang untuk gambar (dalam kB).',
	'user_deleted' => 'Pengguna dihapus',
	'user_created' => 'Pengguna dibuat',
	'user_updated' => 'Pengguna diperbarui',
	'change_saved' => 'Perubahan disimpan!',
	'confirm_delete' => [
		'header' => 'Delete user',
		'message' => 'Delete the user ":username"? Their albums and photos will be transferred to you. This cannot be undone.',
	],
	'create_edit' => [
		'server_path' => 'Jalur impor server',
		'server_path_hint' => 'Kosong: impor dari server dinonaktifkan. "/": seluruh server. Jika tidak: hanya folder ini dan di bawahnya.',
		'upload_rights' => 'Pengguna dapat mengunggah konten.',
		'edit_rights' => 'Pengguna dapat mengubah profil mereka (nama pengguna, kata sandi).',
		'share_rights' => 'Pengguna dapat membagikan album mereka.',
		'content_rights' => 'Pengguna dapat mengedit, memindahkan, dan menghapus konten mereka sendiri.',
		'mcp_rights' => 'Pengguna dapat menggunakan server MCP (asisten AI).',
		'admin_rights' => 'Pengguna memiliki hak admin.',
		'upload_trust_level' => 'Tingkat kepercayaan unggahan',
		'upload_trust_level_check' => 'Periksa (Check) – unggahan memerlukan persetujuan admin sebelum menjadi publik.',
		'upload_trust_level_monitor' => 'Pantau (Monitor) – unggahan bersifat publik kecuali ditandai karena konten.',
		'upload_trust_level_trust_but_verify' => 'Percaya tapi Verifikasi (Trust but Verify) – unggahan bersifat publik; hasil peninjauan disetujui otomatis, temuan blokir dapat dikonfigurasi.',
		'upload_trust_level_trusted' => 'Terpercaya (Trusted) – unggahan langsung bersifat publik.',
		'trust_level_options' => [
			'trusted' => 'Terpercaya',
			'trust_but_verify' => 'Percaya tapi Verifikasi',
			'monitor' => 'Pantau',
			'check' => 'Periksa',
		],
		'quota' => 'Pengguna memiliki batas kuota.',
		'quota_kb' => 'kuota dalam kB (0 untuk default)',
		'note' => 'Catatan admin (tidak terlihat secara publik)',
		'create' => 'Buat',
		'edit' => 'Edit',
	],
	'invite' => [
		'button' => 'Undang pengguna',
		'links_are_not_revokable' => 'Tautan undangan tidak dapat dicabut.',
		'link_is_valid_x_days' => 'Tautan ini berlaku selama %d hari.',
	],
	'line' => [
		'owner' => 'Pemilik',
		'admin' => 'Pengguna admin',
		'edit' => 'Edit',
		'delete' => 'Hapus',
	],
];
