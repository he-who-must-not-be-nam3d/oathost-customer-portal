<?php

namespace App\Enums;

enum SectionStatus: string
{
    case Ready = 'ready';
    case Empty = 'empty';
    case Stale = 'stale';
    case Error = 'error';
    case Loading = 'loading';
}
