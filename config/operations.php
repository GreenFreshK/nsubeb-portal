<?php

// Starter reference values for the operational modules, seeded once and then managed in Configuration Centre.
// Format "Name" or "Name:1" where 1 sets the catalog eligible flag (attendance: counts as attended; delivery: counts as covered).
return [
    'references' => [
        'card_revocation' => 'Lost,Damaged,Separation from service,Data correction,Withdrawn',
        'attendance_status' => 'Present:1,Absent,Late:1,Excused',
        'leave_type' => 'Annual leave,Sick leave,Maternity leave,Study leave,Official duty',
        'behaviour_domain' => 'Affective,Psychomotor',
        'behaviour' => '',
        'behaviour_rating' => '',
        'subject_choice' => '',
        'delivery_status' => 'Delivered:1,Partly delivered,Postponed,Not delivered',
        'library_category' => 'Textbooks,Curriculum,Publications,Reference,Teaching materials',
        'inventory_category' => 'Furniture,Books,Stationery,ICT equipment,Sanitation',
        'measure' => 'Piece,Carton,Pack,Set',
        'stock_reason' => 'Damage,Loss,Count adjustment,Expiry',
        'inspection_type' => 'Routine,Follow-up,Special',
        'finding_severity' => 'Low,Medium,High,Critical',
        'lesson_field' => '',
    ],
];
