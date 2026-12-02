<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Print branding — the letterhead of every printed sheet
    |--------------------------------------------------------------------------
    | Single source of truth for the official form's header and control
    | numbers. Titles are per-document (`documents.*`) so a document rename
    | or a Khmer correction never touches Blade or a service — change the
    | env/key and rebuild nothing.
    */
    'company_name' => env('PRINT_COMPANY_NAME', 'Hitachi Elevator (Cambodia) Co., Ltd.'),
    'company_name_kh' => env('PRINT_COMPANY_NAME_KH', 'ហ៊ីតាឈិ អេលីវេធ័រ(ខេមបូឌា) ឯ.ក'),

    'address_lines' => [
        env('PRINT_ADDRESS_1', '#713B, VengSreng Street, TrapeangThloeng Village'),
        env('PRINT_ADDRESS_2', 'SangkatChaom Chau, Khan PouSenchey, Phnom Penh, Cambodia, 120910.'),
    ],

    'tel' => env('PRINT_TEL', '+855-23-231-229'),

    /* Form-control number printed in the sheet footer (e.g. F-PM06-01-02).
       Kept as the fallback for any sheet without a per-document number. */
    'form_number' => env('PRINT_FORM_NUMBER', 'F-PM06-01-02'),

    /*
    | Public-disk path to the company logo in the sheet header (right of the
    | letterhead). Null/empty prints the aligned empty placeholder. Rendered
    | as a data-URI — the PDF renderer never fetches over the network.
    */
    'logo' => env('PRINT_LOGO'),

    /*
    |--------------------------------------------------------------------------
    | Document titles and form numbers (dynamic — nothing user-facing in Blade)
    |--------------------------------------------------------------------------
    */
    'documents' => [
        'purchase_request' => [
            'title' => env('PRINT_PR_TITLE', 'HEC Purchase Requisition Form'),
            'title_kh' => env('PRINT_PR_TITLE_KH', 'លិខិតស្នើទំនិញ'),
            'form_number' => env('PRINT_PR_FORM_NUMBER', 'F-PM06-01-02'),
        ],
        'supplier_evaluation' => [
            'title' => env('PRINT_SE_TITLE', 'Supplier Selection - PRICE COMPARISON for APPROVAL'),
            'title_kh' => env('PRINT_SE_TITLE_KH', ''),
            'form_number' => env('PRINT_SE_FORM_NUMBER', 'F-PM06-03-05'),

            /*
            | The four boxes of F-PM06-03-05, printed when a document has no
            | approval round yet. Titles/positions are form constants; names
            | stay empty until the approval engine fills them from a round's
            | steps — the sheet never invents a signer.
            */
            'signature_roles' => [
                ['key' => 'prepare', 'title' => 'Prepare by', 'position' => 'Procurement TeamLeader'],
                ['key' => 'check', 'title' => 'Check by', 'position' => 'HR & IT Department Manager'],
                ['key' => 'certify', 'title' => 'Certify by', 'position' => 'General Manager'],
                ['key' => 'approve', 'title' => 'Approve by', 'position' => 'Managing Director'],
            ],
        ],
    ],
];
