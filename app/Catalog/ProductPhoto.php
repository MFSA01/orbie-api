<?php

namespace App\Catalog;

/**
 * One product picture found by ProductPhotos.
 *
 * @param  string  $type  'foto' or 'ilustrasi'
 */
final readonly class ProductPhoto
{
    public function __construct(public string $url, public string $type) {}
}
