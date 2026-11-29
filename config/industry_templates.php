<?php

return [
    'Healthcare' => [
        'administration' => ['name' => 'Hospital administration', 'categories' => ['Staff behaviour']],
        'outpatient' => ['name' => 'Outpatient department', 'categories' => ['Outpatient waiting time', 'Doctor communication']],
        'inpatient' => ['name' => 'Inpatient department', 'categories' => []],
        'admission' => ['name' => 'Admission', 'categories' => ['Admission delays']],
        'registration' => ['name' => 'Registration', 'categories' => ['Registration']],
        'billing' => ['name' => 'Billing', 'categories' => ['Billing']],
        'insurance' => ['name' => 'Insurance', 'categories' => ['Insurance processing']],
        'discharge' => ['name' => 'Discharge', 'categories' => ['Discharge delays']],
        'nursing' => ['name' => 'Nursing', 'categories' => ['Nursing services']],
        'pharmacy' => ['name' => 'Pharmacy', 'categories' => ['Pharmacy']],
        'laboratory' => ['name' => 'Laboratory', 'categories' => ['Diagnostics']],
        'radiology' => ['name' => 'Radiology', 'categories' => ['Diagnostics']],
        'emergency' => ['name' => 'Emergency', 'categories' => []],
        'housekeeping' => ['name' => 'Housekeeping', 'categories' => ['Housekeeping']],
        'dietary' => ['name' => 'Dietary services', 'categories' => ['Food services']],
        'security' => ['name' => 'Security', 'categories' => ['Security', 'Parking']],
        'facilities' => ['name' => 'Facilities', 'categories' => ['Infrastructure']],
        'it' => ['name' => 'IT', 'categories' => ['Digital services']],
        'patient_experience' => ['name' => 'Patient experience', 'categories' => []],
        'medical_quality' => ['name' => 'Medical quality and safety', 'categories' => ['Patient safety concerns']],
    ],
    'Hospitality' => [
        'reception' => ['name' => 'Reception', 'categories' => ['Check-in', 'Billing', 'Guest communication']],
        'housekeeping' => ['name' => 'Housekeeping', 'categories' => ['Room condition', 'Cleanliness']],
        'food_service' => ['name' => 'Food service', 'categories' => ['Food quality', 'Wait time']],
    ],
];
