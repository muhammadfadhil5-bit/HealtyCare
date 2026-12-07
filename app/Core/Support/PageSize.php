<?php

namespace App\Core\Support;

use Illuminate\Http\Request;

class PageSize
{
    public static function from(Request $request): int
    {
        $size = (int) $request->query('per_page', 20);

        return in_array($size, [10, 20, 50], true) ? $size : 20;
    }
}
