<?php

namespace App;

/**
 * Jenis isi postingan gallery: foto yang diupload admin, atau video YouTube.
 */
enum GalleryMediaType: string
{
    case Image = 'image';
    case Youtube = 'youtube';
}
