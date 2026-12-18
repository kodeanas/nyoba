<?php

namespace App\Exceptions;

use Exception;

/**
 * Gagal berkomunikasi dengan penyedia pembayaran (kunci belum diisi, koneksi putus, atau API menolak request).
 */
class PaymentGatewayException extends Exception {}
