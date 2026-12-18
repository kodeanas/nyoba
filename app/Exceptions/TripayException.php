<?php

namespace App\Exceptions;

/**
 * Gagal berkomunikasi dengan Tripay (kunci belum diisi, koneksi putus, atau API menolak request).
 */
class TripayException extends PaymentGatewayException {}
