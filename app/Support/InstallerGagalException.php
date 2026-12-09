<?php

namespace App\Support;

use RuntimeException;

/**
 * Kegagalan instalasi dengan pesan aman untuk ditampilkan ke operator.
 * Pesan tidak boleh memuat kata sandi database maupun kata sandi admin.
 */
class InstallerGagalException extends RuntimeException {}
