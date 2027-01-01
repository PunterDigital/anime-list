<?php

namespace App\Support;

enum EmailProofResult
{
    case Confirmed;
    case Changed;
    case Taken;
    case Invalid;
}
