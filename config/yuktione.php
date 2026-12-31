<?php

return [
    'name' => env('YUKTIONE_NAME', 'YuktiOne'),

    /*
    | Official public inbox for the contact page.
    */
    'email' => env('YUKTIONE_SUPPORT_EMAIL', 'info@yuktione.in'),

    /*
    | Outbound email presentation (subjects use yuktione.name; SMTP from uses mail.php).
    */
    'mail' => [
        'public_url' => env('YUKTIONE_PUBLIC_URL', 'https://yuktione.in'),
        'logo' => 'frontend/assets/Yuktione_logo.png',
    ],

    /*
    | Phone and hours are the values stored on the contact details record.
    | No street address is published there, so the contact page must not invent one.
    */
    'phone_display' => '+91 96050 08040',
    'phone_tel' => '+919605008040',
    'hours' => 'Monday to Friday, 9am–6pm. Saturday, 9am–2pm.',
    'address' => null,

    /*
    | Category hub "Chat on WhatsApp" enquiries (All Categories cards).
    | number: digits only for wa.me (no + or spaces).
    */
    'category_enquiry_whatsapp' => [
        'number' => env('YUKTIONE_CATEGORY_ENQUIRY_WHATSAPP', '919064188500'),
        'message' => 'Hi, I am interested in %s services at YuktiOne. I would like to know more about the available experts, consultation process, pricing and session availability. Could you please guide me?',
    ],

    /*
    | Public programmes listing and programme cards. Keep the code in place;
    | flip this to true when programmes should appear again.
    */
    'programmes_enabled' => false,

    /*
    |--------------------------------------------------------------------------
    | Placeholder expert ratings
    |--------------------------------------------------------------------------
    | TEMPORARY. While real ratings are not live, expert cards without approved
    | reviews show a stable placeholder rating so the card design is complete.
    | Set YUKTIONE_PLACEHOLDER_RATINGS=false (or this to false) to show only
    | real ratings.
    */
    'placeholder_ratings' => env('YUKTIONE_PLACEHOLDER_RATINGS', true),

    /*
    |--------------------------------------------------------------------------
    | Homepage topic layout (Priority 4 — awaiting client confirmation)
    |--------------------------------------------------------------------------
    | single-row  — current Task 55 / Priority 3 default (one horizontal rail)
    | label-wrap  — single-row cards with readable two-line topic labels
    | two-row     — two rows of topic cards that scroll together
    |
    | Preview without changing config: /?topic_layout=two-row|label-wrap|single-row
    */
    'topic_layout' => env('YUKTIONE_TOPIC_LAYOUT', 'single-row'),

    /*
    |--------------------------------------------------------------------------
    | Nutrition catalogue development preview
    |--------------------------------------------------------------------------
    | Imported Food Master rows stay unpublished. Local developers may preview
    | draft catalogue records only when this flag is explicitly enabled AND the
    | app environment is local/testing. Never enable in production.
    |
    | Enable locally (both required):
    |   YUKTIONE_NUTRITION_CATALOGUE_PREVIEW=true
    |   YUKTIONE_NUTRITION_PREVIEW_USER_IDS=1,2
    | The allow-list is mandatory. An empty list means preview stays off.
    | Never enable in production.
    */
    'nutrition' => [
        'catalogue_preview' => [
            'enabled' => (bool) env('YUKTIONE_NUTRITION_CATALOGUE_PREVIEW', false),
            'allowed_user_ids' => array_values(array_filter(array_map(
                static fn ($id) => (int) trim((string) $id),
                explode(',', (string) env('YUKTIONE_NUTRITION_PREVIEW_USER_IDS', ''))
            ))),
        ],
    ],
];
