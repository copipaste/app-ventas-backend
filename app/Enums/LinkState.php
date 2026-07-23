<?php

namespace App\Enums;

enum LinkState: string
{
    case Available = 'available';
    case Reserved = 'reserved';
    case Sold = 'sold';
    case Disabled = 'disabled';
}
