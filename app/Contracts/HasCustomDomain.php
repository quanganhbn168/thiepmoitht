<?php

namespace App\Contracts;

use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Loại thiệp có thể gắn tên miền riêng của khách.
 */
interface HasCustomDomain
{
    public function customDomain(): MorphOne;

    /**
     * Đường dẫn gốc của thiệp trên tên miền hệ thống, vd /hoi-ngo/toan-nam-15-nam.
     * Trên tên miền riêng, "/" chính là đường dẫn này.
     */
    public function customDomainBasePath(): string;
}
