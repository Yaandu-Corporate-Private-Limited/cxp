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
    'Retail' => [
        'store_operations' => ['name' => 'Store operations', 'categories' => ['Checkout queues', 'Store accessibility']],
        'merchandising' => ['name' => 'Merchandising', 'categories' => ['Product availability', 'Price discrepancies']],
        'returns' => ['name' => 'Returns and exchanges', 'categories' => ['Return delays', 'Refund status']],
        'order_fulfilment' => ['name' => 'Order fulfilment', 'categories' => ['Order pickup', 'Delivery delays']],
    ],
    'Education' => [
        'admissions' => ['name' => 'Admissions', 'categories' => ['Application status', 'Enrolment support']],
        'academic_services' => ['name' => 'Academic services', 'categories' => ['Course scheduling', 'Assessment communication']],
        'student_support' => ['name' => 'Student support', 'categories' => ['Accessibility support', 'Student enquiries']],
        'campus_services' => ['name' => 'Campus services', 'categories' => ['Campus facilities', 'Transport']],
    ],
    'Financial services' => [
        'account_services' => ['name' => 'Account services', 'categories' => ['Account opening', 'Account maintenance']],
        'payments' => ['name' => 'Payments', 'categories' => ['Transfer delays', 'Payment disputes']],
        'lending' => ['name' => 'Lending', 'categories' => ['Application status', 'Repayment enquiries']],
        'digital_banking' => ['name' => 'Digital banking', 'categories' => ['Online access', 'Mobile banking']],
    ],
];
