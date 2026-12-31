<?php

namespace App\Enum;

enum ProductStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
}
