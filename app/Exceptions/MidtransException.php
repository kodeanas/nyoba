<?php

namespace App\Exceptions;

use Exception;

/**
 * Gagal berkomunikasi dengan Midtrans (kunci belum diisi, koneksi putus, atau API menolak request).
 */
class MidtransException extends Exception {}
