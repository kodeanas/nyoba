<?php

namespace App\Exceptions;

/**
 * Gagal berkomunikasi dengan Midtrans (kunci belum diisi, koneksi putus, atau API menolak request).
 */
class MidtransException extends PaymentGatewayException {}
