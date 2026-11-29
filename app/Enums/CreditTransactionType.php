<?php

namespace App\Enums;

enum CreditTransactionType: string
{
    /** A succeeded generation, charged at its actual cost (negative amount). */
    case GenerationCharge = 'generation_charge';

    /** Credits bought by the user (positive amount). */
    case Purchase = 'purchase';
}
