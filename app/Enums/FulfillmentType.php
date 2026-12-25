<?php

namespace App\Enums;

enum FulfillmentType: string
{
    case Ready = 'ready';
    case PreorderResin = 'preorder_resin';
}
