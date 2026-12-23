<?php
require_once __DIR__ . '/security_helper.php';

ukmi_respond_error(410, false, [
	'headline' => 'Fitur Dinonaktifkan',
	'message' => 'Fitur unduhan asesmen saat ini dinonaktifkan (410)',
	'subdesc' => 'Halaman asesmen dan unduhan file asesmen tidak lagi digunakan.',
]);
