<?php

namespace App\Enums;

enum DocumentNumberSource: string
{
    case Inherited = 'inherited';
    case Generated = 'generated';
    case Imported = 'imported';
}
