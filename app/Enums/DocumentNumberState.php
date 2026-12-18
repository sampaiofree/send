<?php

namespace App\Enums;

enum DocumentNumberState: string
{
    case Reserved = 'reserved';
    case Assigned = 'assigned';
    case Abandoned = 'abandoned';
}
