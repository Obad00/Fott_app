<?php

namespace App\Enums;

enum SettingType: string
{
    case Integer = 'int';
    case String = 'string';
    case Boolean = 'bool';
    case List = 'list';
}
