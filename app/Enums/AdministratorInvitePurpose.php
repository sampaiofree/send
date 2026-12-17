<?php

namespace App\Enums;

enum AdministratorInvitePurpose: string
{
    case Provision = 'provision';
    case Recovery = 'recovery';
}
