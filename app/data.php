<?php
declare(strict_types=1);

const CONDITIONS = ['Brand New', 'Like New', 'Slightly Used', 'Defective / Parts Only'];

const LOCATIONS = [
    '' => 'All Locations',
    'metro manila' => 'Metro Manila',
    'quezon city' => 'Quezon City',
    'makati' => 'Makati City',
    'pasig' => 'Pasig City',
    'taguig' => 'Taguig',
    'manila' => 'Manila',
    'binan' => 'Biñan, Laguna',
    'cavite' => 'Cavite',
    'muntinlupa' => 'Muntinlupa',
    'san pedro' => 'San Pedro',
    'cebu' => 'Cebu',
    'davao' => 'Davao',
];

function support_categories(): array
{
    return [
        'Report a Listing or Seller' => [
            'Fake or Counterfeit Hardware',
            'Suspicious Seller or Phishing',
            'Misleading Price or Description',
            'Duplicate or Spam Listings'
        ],
        'Transaction Dispute' => [
            'Seller Unresponsive After Payment',
            'Item Defective / Dead on Arrival (DOA)',
            'Meetup No-Show or Late Cancellation',
            'Seller Refusing Agreed Warranty'
        ],
        'Account & Security' => [
            'Cannot Log In or Reset Password',
            'Account Security / Suspicious Activity',
            'Change Email or Account Details'
        ],
        'Website Technical Bug' => [
            'Image Upload Failing',
            'Chat or Messaging Not Working',
            'Search or Filter Errors'
        ],
        'General Inquiry / Feedback' => [
            'Feature Suggestion',
            'Partnership or Advertising',
            'General Question'
        ]
    ];
}
