<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Markup
    |--------------------------------------------------------------------------
    |
    | Users pay Pixelforge's cost plus this percentage. Charges are kept in
    | nanodollars (1e-9 USD) and rounded up to the next whole nanodollar.
    |
    */

    'markup_percent' => (int) env('BILLING_MARKUP_PERCENT', 25),

];
