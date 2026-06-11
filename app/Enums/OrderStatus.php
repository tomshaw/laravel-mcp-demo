<?php

namespace App\Enums;

enum OrderStatus: string
{
    case InProcess = 'In Process';
    case Shipped = 'Shipped';
    case OnHold = 'On Hold';
    case Disputed = 'Disputed';
    case Resolved = 'Resolved';
    case Cancelled = 'Cancelled';
}
