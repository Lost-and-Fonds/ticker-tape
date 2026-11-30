<?php

declare(strict_types=1);

namespace TickerTape;

enum SourcePartKind
{
    case Text;
    case Cdata;
    case Comment;
    case ProcessingInstruction;
}
