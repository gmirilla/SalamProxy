<?php

/*
| What the field-mapping screen may offer. Anything not listed here cannot be selected,
| which keeps the screen from becoming a way to read arbitrary Elite columns.
|
| required: always | I (individual clients) | C (corporate clients), from the NAICOM collection.
*/

return [
    'client' => [
        'api_fields' => [
            'clientType' => ['label' => 'Client type (I / C)', 'required' => 'always'],
            'addressState' => ['label' => 'State', 'required' => 'always'],
            'primaryCompany' => ['label' => 'Primary insurer code', 'required' => 'always'],
            'firstName' => ['label' => 'First name', 'required' => 'I'],
            'surname' => ['label' => 'Surname', 'required' => 'I'],
            'birthday' => ['label' => 'Birthday', 'required' => 'I'],
            'gender' => ['label' => 'Gender', 'required' => 'I'],
            'nin' => ['label' => 'NIN', 'required' => 'I'],
            'cacRegNo' => ['label' => 'CAC number', 'required' => 'C'],
            'sector' => ['label' => 'Sector', 'required' => 'C'],
            'fullName' => ['label' => 'Full name', 'required' => null],
            'bvn' => ['label' => 'BVN', 'required' => null],
            'clientEmail' => ['label' => 'Email', 'required' => null],
            'clientPhoneNo' => ['label' => 'Phone', 'required' => null],
        ],

        // Keys are what the row passed to the engine must contain (see EliteClientSource).
        'elite_fields' => [
            'partner.name' => 'Customer name',
            'partner.firstname' => 'First name',
            'partner.lastname' => 'Last name',
            'partner.is_company' => 'Is a company',
            'partner.gender' => 'Gender',
            'partner.dob' => 'Date of birth',
            'partner.x_national_Id_number' => 'National ID number',
            'partner.bvn' => 'BVN',
            'partner.x_cac' => 'CAC number',
            'partner.email' => 'Email',
            'partner.phone' => 'Phone',
            'partner.mobile' => 'Mobile',
            'partner.state_code' => 'State (Elite state code)',
        ],

        'config_values' => ['naicom.company_code' => 'Our NAICOM company code (.env)'],
    ],
];
