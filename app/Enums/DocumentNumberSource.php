<?php

namespace App\Enums;

enum DocumentNumberSource: string
{
    case Generated = 'generated';
    case Imported = 'imported';
}
