<?php

return [

    'manual_bank_transfer' => [

        'enabled' => (bool) env(
            'PAYMENT_MANUAL_BANK_TRANSFER_ENABLED',
            false
        ),

        'provider' => 'MANUAL',

        'method' => 'BANK_TRANSFER',

        /*
         |--------------------------------------------------------------------------
         | Payment Deadline
         |--------------------------------------------------------------------------
         |
         | Batas waktu customer menyelesaikan pembayaran.
         |
         */

        'payment_due_minutes' => (int) env(
            'PAYMENT_DUE_MINUTES',
            15
        ),

        'bank_name' => env(
            'PAYMENT_BANK_NAME'
        ),

        'account_number' => env(
            'PAYMENT_ACCOUNT_NUMBER'
        ),

        'account_name' => env(
            'PAYMENT_ACCOUNT_NAME'
        ),

    ],

];
