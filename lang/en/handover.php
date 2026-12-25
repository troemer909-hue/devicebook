<?php

return [
    'decommissioned' => 'Decommissioned devices are not handed over.',
    'target_unknown' => 'The target customer does not exist or is not accessible.',
    'same_organization' => 'The target customer is the current customer. Use the device data to change the site.',
    'site_unknown' => 'The site does not belong to the target customer or is not accessible.',
    'category_unknown' => 'The data category “:category” does not exist.',
    'open_items' => 'There are open items (:items). Please close them or hand over with “transfer open items”.',
    'categories' => [
        'core' => 'Master data, technical values and status history',
        'components' => 'Components',
        'manufacturer_documents' => 'Manufacturer documents and conformity records',
        'service_documents' => 'Reports and records on maintenance, inspection and service',
        'commercial' => 'Commercial (purchase date, invoices, delivery notes)',
        'personal' => 'Personal data and customer notes',
    ],
    'reasons' => [
        'sale' => 'Sale',
        'move' => 'Relocation',
        'other' => 'Other',
    ],
];
