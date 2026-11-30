<?php

declare(strict_types=1);

namespace TickerTape;

enum Validity
{
    case Valid;
    case Invalid;
    case Ambiguous;
    case Unsupported;
    case Absent;
}
