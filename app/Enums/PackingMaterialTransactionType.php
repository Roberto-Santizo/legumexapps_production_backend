<?php

namespace App\Enums;

enum PackingMaterialTransactionType: int
{
    case Delivery = 1;
    case Return = 2;
}
